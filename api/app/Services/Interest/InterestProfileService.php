<?php

namespace App\Services\Interest;

use Illuminate\Support\Facades\DB;

/**
 * Per-user taste profile: the centroid of the articles the user upvoted and
 * of those they downvoted. Everything is keyed by user_id; nothing here ever
 * reads another user's rows.
 */
class InterestProfileService
{
    /** Votes needed before the profile influences ranking. */
    public const MIN_VOTES = 10;

    /** How strongly similarity to downvoted articles counts against an article. */
    public const NEGATIVE_WEIGHT = 0.5;

    public function recompute(int $userId): void
    {
        $votes = DB::table('news_article_votes')
            ->where('user_id', $userId)
            ->where('model', Embedding::MODEL)
            ->whereNotNull('vector')
            ->get(['direction', 'vector']);

        $positive = $votes->where('direction', 1)->map(fn ($v) => VectorMath::unpack($v->vector))->values()->all();
        $negative = $votes->where('direction', -1)->map(fn ($v) => VectorMath::unpack($v->vector))->values()->all();

        $positiveCentroid = VectorMath::centroid($positive);
        $negativeCentroid = VectorMath::centroid($negative);

        DB::table('user_interest_profiles')->upsert([[
            'user_id' => $userId,
            'model' => Embedding::MODEL,
            'positive' => $positiveCentroid ? VectorMath::pack($positiveCentroid) : null,
            'negative' => $negativeCentroid ? VectorMath::pack($negativeCentroid) : null,
            'positive_count' => count($positive),
            'negative_count' => count($negative),
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['user_id'], ['model', 'positive', 'negative', 'positive_count', 'negative_count', 'updated_at']);
    }

    /**
     * Interest score per article id (higher = more like what the user liked).
     * Empty until the user has MIN_VOTES votes, and for articles not embedded yet.
     *
     * @param  iterable<int>  $articleIds
     * @return array<int, float>
     */
    public function scores(int $userId, iterable $articleIds): array
    {
        $profile = DB::table('user_interest_profiles')->where('user_id', $userId)->first();

        if (! $profile
            || $profile->model !== Embedding::MODEL
            || $profile->positive_count + $profile->negative_count < self::MIN_VOTES) {
            return [];
        }

        $positive = $profile->positive ? VectorMath::unpack($profile->positive) : null;
        $negative = $profile->negative ? VectorMath::unpack($profile->negative) : null;

        $scores = [];
        $rows = DB::table('news_article_embeddings')
            ->whereIn('news_article_id', collect($articleIds)->all())
            ->where('model', Embedding::MODEL)
            ->get(['news_article_id', 'vector']);

        foreach ($rows as $row) {
            $vector = VectorMath::unpack($row->vector);
            $scores[$row->news_article_id] = ($positive ? VectorMath::dot($vector, $positive) : 0.0)
                - self::NEGATIVE_WEIGHT * ($negative ? VectorMath::dot($vector, $negative) : 0.0);
        }

        return $scores;
    }
}
