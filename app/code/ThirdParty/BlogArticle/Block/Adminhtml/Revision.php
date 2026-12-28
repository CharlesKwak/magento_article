<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\Revision\Snapshot;
use ThirdParty\BlogArticle\Model\Revision\Workflow;

class Revision extends Template
{
    public function __construct(
        Template\Context $context,
        private Workflow $workflow,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function canApprove(): bool
    {
        return $this->_authorization->isAllowed('ThirdParty_BlogArticle::approve_revisions');
    }

    public function editorHash(): string
    {
        $id = (int) $this->getRequest()->getParam('post_id');
        if (!$id || !$this->_authorization->isAllowed('ThirdParty_BlogArticle::revisions')
            || !$this->_authorization->isAllowed('Magento_Catalog::products')) {
            return '';
        }
        try {
            return $this->workflow->current($id)['hash'];
        } catch (LocalizedException) {
            return '';
        }
    }

    public function pageData(): array
    {
        $postId = max(0, (int) $this->getRequest()->getParam('post_id'));
        $id = max(0, (int) $this->getRequest()->getParam('revision_id'));
        $page = max(1, (int) $this->getRequest()->getParam('p'));
        $history = $this->workflow->history($postId, $page);
        $data = compact('postId', 'id', 'page', 'history');
        if ($postId) {
            try {
                $live = $this->workflow->current($postId);
                $row = $id ? $this->workflow->revision($postId, $id) : null;
                $draft = $row['snapshot'] ?? $live;
                if ($draft['scope']['store_id'] !== $live['scope']['store_id']) {
                    throw new LocalizedException(__('The store scope of this post changed.'));
                }
                $diff = Snapshot::differences($live, $draft);
                return $data + compact('live', 'row', 'draft', 'diff');
            } catch (LocalizedException $error) {
                $data['error'] = $error->getMessage();
            }
        }
        return $data;
    }

    public function productTokens(array $draft): string
    {
        $products = reset($draft['catalog']);
        $tokens = [];
        foreach ($draft['product_ids'] as $id) {
            $tokens[] = isset($products[$id]['sku']) ? PostProductLink::skuToken($products[$id]['sku']) : 'id:' . $id;
        }
        return implode(', ', $tokens);
    }

    public function renderValue(mixed $value): string
    {
        return is_array($value)
            ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
            : (string) $value;
    }
}
