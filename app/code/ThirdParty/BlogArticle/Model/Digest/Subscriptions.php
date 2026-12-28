<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Digest;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Encryption\EncryptorInterface;
use Psr\Log\LoggerInterface;

class Subscriptions
{
    public const TABLE = 'thirdparty_blogarticle_digest';
    public const LIMIT = 'thirdparty_blogarticle_digest_limit';

    public function __construct(
        private ResourceConnection $resource,
        private EncryptorInterface $encryptor,
        private Topics $topics,
        private Mailer $mail,
        private LoggerInterface $logger
    ) {
    }

    public function request(int $store, int $topic, string $address, bool $consent, string $ip): void
    {
        $email = Policy::email($address);
        if (!$consent || !$email || $topic < 1 || !$this->topics->enabled($store)
            || !$this->allow('source:' . $ip, 10) || !$this->allow('target:' . $email, 3)
        ) {
            return;
        }

        $choices = $this->topics->choices($store, $topic);
        if (!isset($choices[$topic])) {
            return;
        }
        $now = time();
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $key = $this->encryptor->hash("blog-digest:$store:$topic:$email");
        $db->delete($table, ['subscription_key = ?' => $key, 'confirmed_at = ?' => 0,
            'requested_at <= ?' => $now - Policy::CONFIRM_SECONDS]);
        $confirm = bin2hex(random_bytes(32));
        $remove = bin2hex(random_bytes(32));
        $hash = hash('sha256', $confirm);
        try {
            $db->insert($table, [
                'subscription_key' => $key,
                'store_id' => $store,
                'category_id' => $topic,
                'contact' => $this->encryptor->encrypt(json_encode([$email, $remove], JSON_THROW_ON_ERROR)),
                'confirm_hash' => $hash,
                'remove_hash' => hash('sha256', $remove),
                'requested_at' => $now,
            ]);
        } catch (DuplicateException) {
            // Never replace an active subscription or invalidate a pending email.
            return;
        }
        try {
            $this->mail->confirmation($store, $email, (string) $choices[$topic], $confirm, $remove);
        } catch (\Throwable) {
            $db->delete($table, ['subscription_key = ?' => $key, 'confirm_hash = ?' => $hash]);
            $this->logger->warning('Blog digest confirmation could not be sent.');
        }
    }

    /** Unsubscribe remains available while sending is disabled or a category is hidden. */
    public function change(int $store, string $action, string $token): bool
    {
        if ($store <= 0 || !Policy::validAction($action, $token)) {
            return false;
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $hash = hash('sha256', $token);
        if ($action === 'unsubscribe') {
            return (bool) $db->delete($table, ['store_id = ?' => $store, 'remove_hash = ?' => $hash]);
        }

        $category = (int) $db->fetchOne($db->select()->from($table, 'category_id')
            ->where('store_id = ?', $store)->where('confirm_hash = ?', $hash));
        if (!$category || !$this->topics->choices($store, $category)) {
            return false;
        }
        $now = time();
        return (bool) $db->update($table, ['confirmed_at' => $now, 'confirm_hash' => null], [
            'store_id = ?' => $store, 'confirm_hash = ?' => $hash, 'confirmed_at = ?' => 0,
            'requested_at > ?' => $now - Policy::CONFIRM_SECONDS,
        ]);
    }

    public function prune(): void
    {
        $db = $this->resource->getConnection();
        $db->delete($this->resource->getTableName(self::LIMIT), ['expires <= ?' => time()]);
        $db->delete($this->resource->getTableName(self::TABLE), [
            'confirmed_at = ?' => 0, 'requested_at <= ?' => time() - Policy::CONFIRM_SECONDS,
        ]);
    }

    /** Each confirmed recipient/topic has at most one send attempt per completed UTC week. */
    public function dispatch(int $store): void
    {
        if (!$this->topics->enabled($store)) {
            return;
        }
        $end = Policy::weekBoundary(time());
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $due = $db->select()->from($table, ['subscription_key', 'category_id', 'remove_hash'])
            ->where('store_id = ?', $store)->where('confirmed_at > 0')->where('confirmed_at < ?', $end)
            ->where('claimed_week < ?', $end)->order('subscription_key')->limit(50);
        foreach ($db->fetchAll($due) as $row) {
            $identity = [
                'subscription_key = ?' => $row['subscription_key'],
                'remove_hash = ?' => $row['remove_hash'],
                'store_id = ?' => $store,
            ];
            // Claim before handing to a transport. Never automatically replay ambiguous deliveries.
            if (!$db->update($table, ['claimed_week' => $end], $identity + ['claimed_week < ?' => $end])) {
                continue;
            }
            try {
                $articles = $this->topics->recommendations($store, (int) $row['category_id'], $end);
                if (!$articles) {
                    continue;
                }
                // A recipient may have opted out while the catalog was being checked.
                $contact = $db->fetchOne($db->select()->from($table, 'contact')
                    ->where('subscription_key = ?', $row['subscription_key'])->where('remove_hash = ?', $row['remove_hash'])
                    ->where('claimed_week = ?', $end)->where('confirmed_at > 0'));
                if (!$contact) {
                    continue;
                }
                [$email, $remove] = json_decode($this->encryptor->decrypt($contact), true, 3, JSON_THROW_ON_ERROR);
                if (Policy::email($email) === $email && hash_equals($row['remove_hash'], hash('sha256', $remove))) {
                    $this->mail->weekly($store, $email, $articles, $remove);
                }
            } catch (\Throwable) {
                $this->logger->warning('Blog digest delivery failed for store {store}.', ['store' => $store]);
            }
        }
    }

    private function allow(string $identity, int $limit): bool
    {
        $hour = intdiv(time(), 3600);
        $key = $this->encryptor->hash("blog-digest-limit:$hour:$identity");
        $db = $this->resource->getConnection();
        $table = $db->quoteIdentifier($this->resource->getTableName(self::LIMIT));
        $db->query(
            'INSERT INTO ' . $table . ' (bucket_key, expires, attempts) VALUES (?, ?, 1)'
            . ' ON DUPLICATE KEY UPDATE attempts = attempts + 1',
            [$key, ($hour + 1) * 3600]
        );
        $count = (int) $db->fetchOne('SELECT attempts FROM ' . $table . ' WHERE bucket_key = ?', [$key]);
        return $count > 0 && $count <= $limit;
    }
}
