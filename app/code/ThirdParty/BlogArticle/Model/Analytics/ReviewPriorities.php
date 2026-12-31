<?php
declare(strict_types=1);

namespace ThirdParty\BlogArticle\Model\Analytics;

use ThirdParty\BlogArticle\Model\Health\Report;

/** Prioritize current findings among the largest measured product click declines. */
class ReviewPriorities
{
    public const LIMIT = 20;

    public function __construct(private Report $health)
    {
    }

    public function forTrends(int $store, array $trends): array
    {
        if ($store < 1) {
            return [];
        }
        $declines = [];
        foreach ($trends as $trend) {
            $id = (int) $trend['post_id'];
            $prior = (int) $trend['prior_clicks'];
            $clicks = (int) $trend['clicks'];
            if ($id > 0 && $prior > $clicks) {
                $declines[$id] = [
                    'id' => $id,
                    'prior_clicks' => $prior,
                    'clicks' => $clicks,
                    'lost' => $prior - $clicks
                ];
            }
        }
        if (!$declines) {
            return [];
        }
        $byLoss = static fn (array $a, array $b): int =>
            ($b['lost'] <=> $a['lost']) ?: ($a['id'] <=> $b['id']);
        uasort($declines, $byLoss);
        $candidates = array_slice($declines, 0, self::LIMIT, true);
        $queue = [];
        foreach ($this->health->forArticles($store, array_keys($candidates)) as $article) {
            // A post may have moved stores or been unpublished since the analytics query.
            $id = $article['id'];
            if (!isset($candidates[$id])) {
                continue;
            }
            $problems = count(array_filter(array_column($article['products'], 'problem')));
            $queue[] = $candidates[$id] + [
                'title' => $article['title'],
                'issues' => $article['issues'],
                'product_problems' => $problems,
                'priority' => $problems ? 1 : ($article['issues'] ? 2 : 3)
            ];
        }
        usort($queue, static fn (array $a, array $b): int =>
            ($a['priority'] <=> $b['priority']) ?: $byLoss($a, $b));
        return $queue;
    }
}
