<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

/** Shared blocks are snapshots. An update never rewrites a live article. */
class PatternLibrary
{
    public const TABLE = 'thirdparty_blogarticle_pattern';

    public function __construct(private ResourceConnection $resource)
    {
    }

    public function all(int $store): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()->from($this->resource->getTableName(self::TABLE))
            ->where('store_id = ?', $store)->order('label ASC')->limit(60));
        foreach ($rows as &$row) {
            $row['blocks'] = json_decode($row['blocks_json'], true, 16, JSON_THROW_ON_ERROR);
            unset($row['blocks_json']);
        }
        return $rows;
    }

    public function single(int $store, int $id, int $version): array
    {
        $db = $this->resource->getConnection();
        $json = $db->fetchOne($db->select()->from($this->resource->getTableName(self::TABLE), 'blocks_json')
            ->where('store_id = ?', $store)->where('pattern_id = ?', $id)->where('version = ?', $version));
        $blocks = $json ? json_decode($json, true, 16, JSON_THROW_ON_ERROR) : [];
        if (count($blocks) !== 1) {
            throw new LocalizedException(__('This pattern changed. Reload the library and review it again.'));
        }
        return $blocks[0];
    }

    public function save(int $store, string $name, array $blocks, int $id = 0, int $version = 0): int
    {
        $name = trim($name);
        $clean = self::normalize($blocks);
        if ($store < 0 || $name === '' || mb_strlen($name) > 100 || $id < 0 || ($id && $version < 1)) {
            throw new LocalizedException(__('Choose a scope and a name of up to 100 characters.'));
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $data = ['label' => $name, 'blocks_json' => json_encode($clean, JSON_THROW_ON_ERROR)];
        if ($id === 0) {
            if (count($this->all($store)) >= 60) {
                throw new LocalizedException(__('This scope already has 60 saved patterns.'));
            }
            $db->insert($table, $data + ['store_id' => $store, 'version' => 1]);
            return (int) $db->lastInsertId($table);
        }
        $current = $db->fetchOne($db->select()->from($table, 'blocks_json')
            ->where('store_id = ?', $store)->where('pattern_id = ?', $id));
        if (!$current || (count(json_decode($current, true, 16, JSON_THROW_ON_ERROR)) === 1) !== (count($clean) === 1)) {
            throw new LocalizedException(__('Keep single blocks separate from multi-block templates.'));
        }
        if (!$db->update($table, $data + ['version' => $version + 1], [
            'pattern_id = ?' => $id, 'store_id = ?' => $store, 'version = ?' => $version
        ])) {
            throw new LocalizedException(__('This pattern changed. Reload the library and review it again.'));
        }
        return $id;
    }

    /** Store portable content only. Never include the post, credentials, model history or SKU links. */
    public static function normalize(array $blocks): array
    {
        if (!$blocks || count($blocks) > 50) {
            throw new LocalizedException(__('Choose between 1 and 50 blocks.'));
        }
        $out = [];
        foreach ($blocks as $block) {
            if (!is_array($block) || !in_array($block['type'] ?? '', WireframeCompiler::BLOCK_TYPES, true)
                || !is_string($block['heading'] ?? '') || !is_string($block['body'] ?? '')
                || mb_strlen($block['heading'] ?? '') > 240 || mb_strlen($block['body'] ?? '') > 4000
            ) {
                throw new LocalizedException(__('Check block types, heading length and body length.'));
            }
            $out[] = [
                'type' => $block['type'], 'heading' => trim($block['heading'] ?? ''),
                'heading_level' => ($block['level'] ?? $block['heading_level'] ?? 2) === 3 ? 3 : 2,
                'body' => trim($block['body'] ?? '')
            ];
        }
        if (count(array_keys(array_column($out, 'type'), 'product_cards_slot', true)) > 1) {
            throw new LocalizedException(__('Keep one product slot per template.'));
        }
        return $out;
    }

    /** The ID prefix survives both the Studio serializer and the wireframe allow-list. */
    public function usages(int $store, int $id): array
    {
        if ($id < 1) {
            return [];
        }
        $db = $this->resource->getConnection();
        $select = $db->select()->from(['s' => $this->resource->getTableName(StateRepository::TABLE)], ['wireframe_json'])
            ->joinInner(['p' => $this->resource->getTableName('thirdparty_blogarticle_post')],
                'p.post_id = s.post_id', ['post_id', 'title'])
            ->where('COALESCE(p.store_id, 0) = ?', $store)
            ->where('s.wireframe_json LIKE ?', '%"id":"lib-' . $id . '-v%')
            ->order('p.post_id ASC');
        $articles = [];
        foreach ($db->fetchAll($select) as $row) {
            $data = json_decode($row['wireframe_json'], true);
            $oldest = null;
            foreach ($data['blocks'] ?? [] as $block) {
                if (preg_match('/^lib-' . $id . '-v([0-9]+)-/', (string) ($block['id'] ?? ''), $match)) {
                    $oldest = min($oldest ?? PHP_INT_MAX, (int) $match[1]);
                }
            }
            if ($oldest !== null) {
                $articles[] = ['id' => (int) $row['post_id'], 'title' => $row['title'], 'version' => $oldest];
            }
        }
        return $articles;
    }
}
