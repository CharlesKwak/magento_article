<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Editorial\Studio;

use Magento\Framework\Exception\LocalizedException;
use ThirdParty\BlogArticle\Model\Revision\Workflow;

/** Prepare a reviewable change for each published article, leaving its live content untouched. */
class PatternDrafts
{
    public function __construct(private PatternLibrary $patterns, private Workflow $workflow)
    {
    }

    public function prepare(int $store, int $id, int $version, int $postId): array
    {
        $pattern = $this->patterns->single($store, $id, $version);
        $live = $this->workflow->current($postId);
        if ($live['scope']['store_id'] !== $store || empty($live['studio']['wireframe']['blocks'])) {
            throw new LocalizedException(__('Reload the library for this scope.'));
        }
        $state = $live['studio'];
        $before = $state['wireframe']['blocks'];
        $ids = array_fill_keys(array_column($before, 'id'), true);
        $updates = [];
        foreach ($before as $i => $old) {
            $key = (string) ($old['id'] ?? '');
            if (!preg_match('/^lib-' . $id . '-v([0-9]+)-/', $key, $match) || (int) $match[1] >= $version) {
                continue;
            }
            $prefix = 'lib-' . $id . '-v' . $version . '-';
            $suffix = $i + 1;
            while (isset($ids[$prefix . 'sec-' . $suffix])) {
                ++$suffix;
            }
            $new = $prefix . 'sec-' . $suffix;
            $ids[$new] = true;
            $updates[$key] = $new;
            $state['wireframe']['blocks'][$i] = ['id' => $new] + $pattern;
        }
        if (!$updates) {
            throw new LocalizedException(__('No pending updates.'));
        }
        $after = $state['wireframe']['blocks'];
        if (count(array_keys(array_column($after, 'type'), 'product_cards_slot', true)) > 1) {
            throw new LocalizedException(__('Keep one product slot per template.'));
        }
        foreach ($state['sitemap']['nodes'] ?? [] as $i => $node) {
            $key = $node['block_id'] ?? '';
            if (isset($updates[$key])) {
                $state['sitemap']['nodes'][$i] = array_replace($node, [
                    'block_id' => $updates[$key], 'title' => $pattern['heading'], 'type' => $pattern['type'],
                    'level' => $pattern['heading_level'], 'skus' => []
                ]);
            }
        }
        return ['before' => $before, 'after' => $after, 'hash' => $live['hash'],
            'content' => $live['fields']['content'], 'state' => $state];
    }

    /** Use the same Studio browser compiler for both sides. Reject independent Classic editor changes. */
    public function propose(int $store, int $id, int $version, int $postId, int $actor, array $input): int
    {
        $change = $this->prepare($store, $id, $version, $postId);
        $clean = static fn(string $html) => str_replace("\r\n", "\n", trim($html));
        if (($input['hash'] ?? '') !== $change['hash']
            || $clean((string) ($input['before'] ?? '')) !== $clean($change['content'])
        ) {
            throw new LocalizedException(__('The live article differs from the wireframe. Review it individually.'));
        }
        return $this->workflow->draft($postId, $change['hash'], [
            'content' => (string) ($input['after'] ?? ''),
            'studio_state_json' => json_encode($change['state'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        ], $actor);
    }
}
