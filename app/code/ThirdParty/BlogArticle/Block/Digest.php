<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Block;

use Magento\Framework\View\Element\Template;
use ThirdParty\BlogArticle\Model\Digest\Topics;

class Digest extends Template
{
    public function __construct(Template\Context $context, private Topics $topics, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function getChoices(): array
    {
        if ($this->getRequest()->getParam('preview') !== null || $this->getRequest()->getParam('reading')) {
            return [];
        }
        return $this->topics->choices((int) $this->_storeManager->getStore()->getId());
    }
}
