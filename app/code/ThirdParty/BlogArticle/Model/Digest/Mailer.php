<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Digest;

use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Store\Model\StoreManagerInterface;

class Mailer
{
    public function __construct(
        private StoreManagerInterface $stores,
        private TransportBuilderFactory $builders,
        private StateInterface $inline
    ) {
    }

    public function confirmation(int $store, string $email, string $topic, string $confirm, string $remove): void
    {
        $this->send('blogarticle_digest_confirm', $store, $email, [
            'topic' => $topic,
            'confirm_url' => $this->link($store, 'confirm', $confirm),
            'remove_url' => $this->link($store, 'unsubscribe', $remove),
        ]);
    }

    public function weekly(int $store, string $email, array $articles, string $remove): void
    {
        $vars = ['topic' => $articles[0]['topic'], 'remove_url' => $this->link($store, 'unsubscribe', $remove)];
        foreach ($articles as $index => $article) {
            $vars['title' . $index] = $article['title'];
            $vars['url' . $index] = $this->stores->getStore($store)->getUrl('blog/post/view', [
                '_nosid' => true, '_scope_to_url' => true, 'id' => $article['id'],
            ]);
        }
        $this->send('blogarticle_digest_weekly', $store, $email, $vars);
    }

    private function link(int $store, string $action, string $token): string
    {
        return $this->stores->getStore($store)->getUrl('blog/digest/manage', [
            '_nosid' => true, '_scope_to_url' => true, '_secure' => true,
            '_query' => ['choice' => $action, 'token' => $token],
        ]);
    }

    private function send(string $template, int $store, string $email, array $vars): void
    {
        $this->inline->suspend();
        try {
            $vars['store_name'] = $this->stores->getStore($store)->getName();
            $this->builders->create()
                ->setTemplateIdentifier($template)
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $store])
                ->setTemplateVars($vars)
                ->setFromByScope('general', $store)
                ->addTo($email)
                ->getTransport()->sendMessage();
        } finally {
            $this->inline->resume();
        }
    }
}
