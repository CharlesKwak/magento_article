<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Catalog;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as Attributes;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as Products;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/** Resolve only public EAV values for already-authorized products, in store scope. */
class GuideComparison
{
    public function __construct(
        private ScopeConfigInterface $config,
        private Attributes $attributes,
        private Products $products
    ) {
    }

    public function describe(array $ids, int $store): array
    {
        $result = ['rows' => [], 'matches' => [], 'criteria' => []];
        if ($store < 1 || !$ids || !$this->config->isSetFlag('blogarticle/shopping/compare', ScopeInterface::SCOPE_STORE, $store)) {
            return $result;
        }
        $profiles = ComparisonProfiles::parse((string) $this->config->getValue(
            'blogarticle/shopping/profiles', ScopeInterface::SCOPE_STORE, $store
        ));
        $categories = [];
        if (array_diff(array_keys($profiles), [0])) {
            $links = $this->products->create()->setStoreId($store)->addIdFilter($ids);
            $links->load()->addCategoryIds();
            foreach ($links as $product) {
                $categories[] = array_map('intval', (array) $product->getCategoryIds());
            }
        }
        $profile = ComparisonProfiles::choose($profiles, $categories);
        $fields = $this->attributes->create()
            ->addFieldToFilter('is_visible_on_front', 1)
            ->addFieldToFilter('is_comparable', 1)
            ->addFieldToFilter('frontend_input', ['in' => ['text', 'select', 'multiselect', 'boolean']])
            ->setOrder('position', 'ASC')->setOrder('main_table.attribute_id', 'ASC');
        if ($profile) {
            $fields->addFieldToFilter('attribute_code', ['in' => array_keys($profile['attributes'])]);
        } else {
            $fields->setPageSize(5);
        }
        $safe = [];
        foreach ($fields as $field) {
            if ($field->getIsVisibleOnFront() && $field->getIsComparable()) {
                $safe[$field->getAttributeCode()] = $field->setStoreId($store);
            }
        }
        if (!$safe) {
            return $result;
        }
        $units = $profile['attributes'] ?? array_fill_keys(array_keys($safe), '');
        $values = $this->products->create()->setStoreId($store)->addIdFilter($ids)
            ->addAttributeToSelect(array_keys($safe))->getItems();
        foreach (array_intersect_key($units, $safe) as $code => $unit) {
            $field = $safe[$code];
            $label = (string) ($field->getStoreLabel($store) ?: $field->getFrontendLabel());
            $cells = [];
            foreach ($ids as $id) {
                $raw = isset($values[$id]) ? $values[$id]->getData($code) : null;
                $value = $raw;
                if ($raw !== null && $raw !== '' && $field->usesSource()) {
                    $value = $field->getSource()->getOptionText($raw);
                }
                $value = trim(strip_tags(is_array($value) ? implode(', ', $value) : (string) $value));
                $cells[$id] = $value === '' ? null : $value . ($unit === '' ? '' : ' ' . $unit);
                foreach ($profile['rules'] ?? [] as $index => $rule) {
                    if ($rule['attribute'] === $code && ComparisonProfiles::match($rule, $value)) {
                        $result['matches'][$id][] = $rule['label'] . ' · ' . $label . ' ' . $cells[$id];
                        $result['criteria'][$index]['label'] = trim($rule['label']);
                        $result['criteria'][$index]['products'][] = $id;
                    }
                }
            }
            if ($profile || array_filter($cells, static fn ($value) => $value !== null)) {
                $result['rows'][] = ['label' => $label, 'cells' => $cells];
            }
        }
        ksort($result['criteria']);
        return $result;
    }
}
