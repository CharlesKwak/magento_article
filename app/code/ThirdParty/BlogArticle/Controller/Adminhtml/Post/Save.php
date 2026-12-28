<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Controller\Adminhtml\Post;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\Editorial\Studio\StateRepository;
use ThirdParty\BlogArticle\Model\FeaturedImageUploader;
use ThirdParty\BlogArticle\Model\PostFactory;
use ThirdParty\BlogArticle\Model\PostProductLink;
use ThirdParty\BlogArticle\Model\PostWriter;
use ThirdParty\BlogArticle\Model\PublicationDate;
use ThirdParty\BlogArticle\Model\UrlKeyGenerator;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'ThirdParty_BlogArticle::posts';

    private PostFactory $postFactory;
    private DataPersistorInterface $dataPersistor;
    private UrlKeyGenerator $urlKeyGenerator;
    private PostProductLink $postProductLink;
    private FeaturedImageUploader $imageUploader;
    private ?StateRepository $studioStates;

    public function __construct(
        Context $context,
        PostFactory $postFactory,
        DataPersistorInterface $dataPersistor,
        UrlKeyGenerator $urlKeyGenerator,
        private PostWriter $postWriter,
        PostProductLink $postProductLink,
        FeaturedImageUploader $imageUploader,
        ?StateRepository $studioStates = null
    ) {
        parent::__construct($context);
        $this->postFactory = $postFactory;
        $this->dataPersistor = $dataPersistor;
        $this->urlKeyGenerator = $urlKeyGenerator;
        $this->postProductLink = $postProductLink;
        $this->imageUploader = $imageUploader;
        $this->studioStates = $studioStates;
    }

    public function execute()
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $data = $this->getRequest()->getPostValue();

        if (!$data) {
            return $resultRedirect->setPath('*/*/');
        }

        $postId = isset($data['post_id']) ? (int) $data['post_id'] : 0;
        $post = $this->postFactory->create();

        if ($postId) {
            $post->load($postId);
            if (!$post->getId()) {
                $this->messageManager->addErrorMessage(__('This post no longer exists.'));
                return $resultRedirect->setPath('*/*/');
            }
        }

        $title = isset($data['title']) ? trim((string) $data['title']) : '';
        $author = isset($data['author']) ? trim((string) $data['author']) : '';
        $content = isset($data['content']) ? trim((string) $data['content']) : '';
        $urlKeyInput = isset($data['url_key']) ? trim((string) $data['url_key']) : '';
        $saveDraft = !empty($data['save_as_draft']);
        if ($saveDraft && $postId && $post->getIsActive()) {
            // Preserve the editor's work without replacing the current publication state.
            $data['is_active'] = 1;
            $data['published_at'] = $post->getPublishedAt();
            $data['tag_ids'] = $data['tag_ids'] ?? [];
            $this->dataPersistor->set('blogarticle_post', $data);
            $this->messageManager->addErrorMessage(
                __('This post is now enabled. Your edits are unsaved. Review them before publishing.')
            );
            return $resultRedirect->setPath('*/*/edit', ['post_id' => $postId]);
        }
        if ($saveDraft) {
            $data['is_active'] = 0;
        }
        $isActive = !empty($data['is_active']) ? 1 : 0;
        $categoryId = isset($data['category_id']) && $data['category_id'] !== ''
            ? (int) $data['category_id']
            : null;
        $tagIds = isset($data['tag_ids']) && is_array($data['tag_ids'])
            ? array_map('intval', $data['tag_ids'])
            : [];
        $featuredImage = isset($data['featured_image']) ? trim((string) $data['featured_image']) : '';
        $metaTitle = isset($data['meta_title']) ? trim((string) $data['meta_title']) : '';
        $metaDescription = isset($data['meta_description']) ? trim((string) $data['meta_description']) : '';
        $metaRobots = isset($data['meta_robots']) ? trim((string) $data['meta_robots']) : '';
        $excerpt = isset($data['excerpt']) ? trim((string) $data['excerpt']) : '';
        $data['tag_ids'] = $tagIds;
        try {
            $publishedAt = PublicationDate::normalize((string) ($data['published_at'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            $this->messageManager->addErrorMessage(__('Enter a valid UTC publication date or leave it blank.'));
            $this->dataPersistor->set('blogarticle_post', $data);
            return $resultRedirect->setPath('*/*/edit', ['post_id' => $postId ?: null]);
        }
        $storeId = isset($data['store_id']) && $data['store_id'] !== ''
            ? (int) $data['store_id']
            : null;

        if ($title === '' || $content === '') {
            $this->messageManager->addErrorMessage(__('Title and content are required.'));
            $this->dataPersistor->set('blogarticle_post', $data);
            return $resultRedirect->setPath('*/*/edit', ['post_id' => $postId ?: null]);
        }

        try {
            $productIds = null;
            if (array_key_exists('product_skus', $data)) {
                if (!is_string($data['product_skus'])) {
                    throw new LocalizedException(__('Enter valid product references or leave the field blank.'));
                }
                $productIds = $this->postProductLink->resolveProductIds($data['product_skus']);
            }
            $uploaded = $this->imageUploader->upload('featured_image_file');
            if ($uploaded) {
                $featuredImage = $uploaded;
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->dataPersistor->set('blogarticle_post', $data);
            return $resultRedirect->setPath('*/*/edit', ['post_id' => $postId ?: null]);
        }

        $urlSource = $urlKeyInput !== '' ? $urlKeyInput : $title;
        $urlKey = $this->urlKeyGenerator->generate(
            $urlSource,
            $post->getId() ? (int) $post->getId() : null
        );

        $post->setTitle($title);
        $post->setAuthor($author !== '' ? $author : null);
        $post->setContent($content);
        $post->setUrlKey($urlKey);
        $post->setExcerpt($excerpt !== '' ? $excerpt : null);
        $post->setFeaturedImage($featuredImage !== '' ? $featuredImage : null);
        $post->setMetaTitle($metaTitle !== '' ? $metaTitle : null);
        $post->setMetaDescription($metaDescription !== '' ? $metaDescription : null);
        $post->setData('meta_robots', $metaRobots !== '' ? $metaRobots : null);
        $post->setPublishedAt($publishedAt);
        $post->setIsActive($isActive);
        $post->setCategoryId($categoryId);
        $post->setStoreId($storeId && $storeId > 0 ? $storeId : null);

        try {
            $this->postWriter->save($post, $tagIds, $productIds);
            if ($this->studioStates !== null
                && isset($data['studio_state_json'])
                && is_string($data['studio_state_json'])
                && trim($data['studio_state_json']) !== ''
                && strlen($data['studio_state_json']) <= 524288
            ) {
                $decodedStudio = json_decode($data['studio_state_json'], true);
                if (is_array($decodedStudio)) {
                    $this->studioStates->save((int) $post->getId(), $decodedStudio);
                }
            }
            $this->messageManager->addSuccessMessage(
                $saveDraft ? __('Draft saved. It is hidden from the storefront.') : __('The blog post has been saved.')
            );
            $this->dataPersistor->clear('blogarticle_post');

            if ($saveDraft || $this->getRequest()->getParam('back')) {
                return $resultRedirect->setPath('*/*/edit', ['post_id' => $post->getId()]);
            }

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Something went wrong while saving the post.'));
        }

        $this->dataPersistor->set('blogarticle_post', $data);
        return $resultRedirect->setPath('*/*/edit', ['post_id' => $postId ?: null]);
    }
}
