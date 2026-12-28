<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Catalog;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ProfileConfig extends Value
{
    public function beforeSave()
    {
        if (!$this->getData('inherit')) {
            try {
                ComparisonProfiles::parse((string) $this->getValue());
            } catch (\InvalidArgumentException) {
                throw new LocalizedException(__('Check the comparison profiles, category IDs, attributes, units and rules.'));
            }
        }
        return parent::beforeSave();
    }
}
