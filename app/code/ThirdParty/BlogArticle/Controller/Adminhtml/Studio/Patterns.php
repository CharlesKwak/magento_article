<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Studio;

use Magento\Backend\App\Action;
use Magento\Backend\Model\Auth\Session;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternDrafts;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\Editorial\Studio\PatternLibrary;
use ThirdParty\BlogArticle\Model\Health\CatalogSnapshot;
use ThirdParty\BlogArticle\Model\Health\Inspection;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\Config;

class Patterns extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::posts';

    public function __construct(
        Action\Context $context,
        private JsonFactory $json,
        private StoreManagerInterface $stores,
        private PatternLibrary $library,
        private PatternDrafts $drafts,
        private Session $authSession,
        private PostProductLink $links,
        private CatalogSnapshot $snapshot,
        private Inspection $inspection,
        private Config $config
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'no-store', true);
        try {
            $input = (array) $this->getRequest()->getPostValue();
            $store = filter_var($input['scope'] ?? null, FILTER_VALIDATE_INT);
            if ($store === false || $store < 0 || ($store && !$this->stores->getStore($store)->isActive())) {
                throw new LocalizedException(__('Choose an active store view.'));
            }
            $action = $input['operation'] ?? '';
            $id = (int) ($input['pattern_id'] ?? 0);
            if ($action === 'check') {
                if (!$this->_authorization->isAllowed('Magento_Catalog::products') || !$store) {
                    throw new LocalizedException(__('Select a store view and verify catalog permissions.'));
                }
                $refs = trim((string) ($input['sku'] ?? ''));
                $ids = $refs === '' ? [] : $this->links->resolveProductIds($refs);
                $article = [
                    'update_time' => gmdate('Y-m-d H:i:s'), 'meta_robots' => (string) ($input['robots'] ?? ''),
                    'content' => (string) ($input['body'] ?? '')
                ];
                $issues = $this->inspection->inspect(
                    $article, $this->snapshot->load($ids, $store), 0, $this->config->allowsDiscovery($store)
                );
                return $result->setData(['issues' => $issues]);
            }
            if ($action === 'prepare' || $action === 'propose') {
                if (!$this->_authorization->isAllowed('ThirdParty_BlogArticle::revisions')
                    || !$this->_authorization->isAllowed('ThirdParty_BlogArticle::patterns')
                    || !$this->_authorization->isAllowed('Magento_Catalog::products')) {
                    throw new LocalizedException(__('Pattern management requires additional permission.'));
                }
                $post = (int) ($input['post_id'] ?? 0);
                $version = (int) ($input['version'] ?? 0);
                if ($action === 'prepare') {
                    $data = $this->drafts->prepare($store, $id, $version, $post);
                    return $result->setData(array_intersect_key($data, array_flip(['hash', 'before', 'after'])));
                }
                $revision = $this->drafts->propose($store, $id, $version, $post,
                    (int) $this->authSession->getUser()->getId(), $input);
                return $result->setData(['review' => $this->getUrl('blogarticle/revision/index',
                    ['post_id' => $post, 'revision_id' => $revision])]);
            }
            if ($action === 'save') {
                if (!$this->_authorization->isAllowed('ThirdParty_BlogArticle::patterns')) {
                    throw new LocalizedException(__('Pattern management requires additional permission.'));
                }
                $payload = (string) ($input['blocks'] ?? '');
                if (strlen($payload) > 1000000) {
                    throw new LocalizedException(__('Template is too large.'));
                }
                $id = $this->library->save($store, (string) ($input['label'] ?? ''),
                    json_decode($payload, true, 16, JSON_THROW_ON_ERROR), $id, (int) ($input['version'] ?? 0));
            }
            $uses = $id ? $this->library->usages($store, $id) : [];
            foreach ($uses as &$use) {
                $use['url'] = $this->getUrl('blogarticle/post/edit', ['post_id' => $use['id']]);
            }
            return $result->setData(['patterns' => $this->library->all($store), 'id' => $id, 'uses' => $uses]);
        } catch (LocalizedException $e) {
            return $result->setData(['error' => $e->getMessage()]);
        } catch (\Throwable) {
            return $result->setData(['error' => (string) __('Check the store, pattern name and product references.')]);
        }
    }
}
