<?php

namespace App\Console\Commands;

use App\Models\NewsArticle;
use App\Services\Interest\ArticleEmbedder;
use App\Services\Interest\Embedding;
use App\Services\Interest\InterestProfileService;
use App\Services\Interest\VectorMath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EmbedNewsCommand extends Command
{
    protected $signature = 'news:embed {--all : Keep going until every article is embedded} {--limit=200 : Articles per batch}';

    protected $description = 'Embed new news articles for the per-user interest model';

    public function handle(ArticleEmbedder $embedder, InterestProfileService $profiles): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $total = 0;

        do {
            $batch = NewsArticle::query()
                ->whereNotIn('id', DB::table('news_article_embeddings')->select('news_article_id'))
                ->orderByDesc('published_at')
                ->limit($limit)
                ->get(['id', 'title', 'summary']);

            $vectors = $embedder->embedArticles($batch);

            foreach ($vectors as $articleId => $vector) {
                DB::table('news_article_embeddings')->insertOrIgnore([
                    'news_article_id' => $articleId,
                    'model' => Embedding::MODEL,
                    'vector' => VectorMath::pack($vector),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $total += count($vectors);
            $this->info('Embedded '.count($vectors).' articles.');
        } while ($this->option('all') && $batch->count() === $limit);

        $this->backfillVotes($profiles);

        return self::SUCCESS;
    }

    /** Votes cast before their article had a vector pick it up now. */
    private function backfillVotes(InterestProfileService $profiles): void
    {
        $pending = DB::table('news_article_votes')
            ->join('news_article_embeddings', 'news_article_embeddings.news_article_id', '=', 'news_article_votes.news_article_id')
            ->whereNull('news_article_votes.vector')
            ->get(['news_article_votes.id', 'news_article_votes.user_id', 'news_article_embeddings.model', 'news_article_embeddings.vector']);

        foreach ($pending as $vote) {
            DB::table('news_article_votes')->where('id', $vote->id)->update(['model' => $vote->model, 'vector' => $vote->vector]);
        }

        foreach ($pending->pluck('user_id')->unique() as $userId) {
            $profiles->recompute($userId);
        }
    }
}
