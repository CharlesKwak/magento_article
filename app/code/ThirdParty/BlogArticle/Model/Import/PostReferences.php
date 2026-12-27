<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Import;

use Magento\Store\Model\StoreManagerInterface;
use ThirdParty\BlogArticle\Model\ResourceModel\Category\CollectionFactory as CategoryCollection;
use ThirdParty\BlogArticle\Model\ResourceModel\Tag\CollectionFactory as TagCollection;

/** Resolve references against the target store without creating terms or downloading media. */
class PostReferences
{
    public function __construct(
        private CategoryCollection $categories,
        private TagCollection $tags,
        private StoreManagerInterface $stores
    ) {
    }

    public function resolve(array $data): array
    {
        if (isset($data['store_id']) && $data['store_id'] !== '' && $data['store_id'] !== '0') {
            $id = $this->positiveId($data['store_id'], 'store_id');
            if ((int) $this->stores->getStore($id)->getId() !== $id) {
                throw new \InvalidArgumentException('Unknown store ID.');
            }
        }

        $category = $this->resolveTerms($data['category_id'] ?? '', $data['category_names'] ?? '', 'category');
        if (count($category) > 1) {
            throw new \InvalidArgumentException('Select one category per post.');
        }
        if ($category || isset($data['category_id'])) {
            $data['category_id'] = $category[0] ?? null;
        }
        $tags = $this->resolveTerms($data['tag_ids'] ?? '', $data['tag_names'] ?? '', 'tag');
        if ($tags || isset($data['tag_ids'])) {
            $data['tag_ids'] = $tags;
        }
        return $data;
    }

    private function resolveTerms(string $ids, string $names, string $kind): array
    {
        $byId = $ids !== '';
        $entries = preg_split('/[,|]/', $byId ? $ids : $names, -1, PREG_SPLIT_NO_EMPTY);
        $factory = $kind === 'category' ? $this->categories : $this->tags;
        $values = [];
        foreach ($entries as $entry) {
            $entry = trim($entry);
            $value = $byId ? $this->positiveId($entry, $kind . ' ID') : $entry;
            $terms = $factory->create();
            $terms->addFieldToFilter($byId ? $kind . '_id' : 'name', ['eq' => $value]);
            if ((int) $terms->getSize() !== 1) {
                throw new \InvalidArgumentException('Missing or ambiguous ' . $kind . ' "' . $entry . '".');
            }
            $values[] = (int) $terms->getFirstItem()->getId();
        }
        return array_values(array_unique($values));
    }

    private function positiveId(string $input, string $field): int
    {
        $id = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || (string) $id !== $input) {
            throw new \InvalidArgumentException('Expected a single positive integer for ' . $field . '.');
        }
        return $id;
    }
}
