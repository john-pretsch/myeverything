<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Models\User;
use App\Services\Interest\Embedding;
use App\Services\Interest\InterestProfileService;
use App\Services\Interest\VectorMath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArticleInterestTest extends TestCase
{
    use RefreshDatabase;

    private NewsSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = NewsSource::forceCreate(['name' => 'S', 'site_url' => 'https://s.test', 'feed_url' => 'https://s.test/rss', 'is_default' => true]);
    }

    /** @param list<float> $direction axis the article points along (padded to the model's size) */
    private function article(string $title, array $direction, int $minutesAgo = 10): NewsArticle
    {
        $article = NewsArticle::create([
            'news_source_id' => $this->source->id,
            'guid' => $title,
            'title' => $title,
            'url' => "https://s.test/{$title}",
            'published_at' => now()->subMinutes($minutesAgo),
        ]);

        $vector = VectorMath::normalize([...$direction, ...array_fill(0, Embedding::DIMENSIONS - count($direction), 0.0)]);
        DB::table('news_article_embeddings')->insert([
            'news_article_id' => $article->id,
            'model' => Embedding::MODEL,
            'vector' => VectorMath::pack($vector),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $article;
    }

    private function user(int $id): User
    {
        $user = User::fromSso(['id' => $id]);
        $user->newsSources()->attach($this->source->id, ['position' => 0]);

        return $user;
    }

    private function feedTitles(User $user, string $query = ''): array
    {
        return array_column($this->actingAs($user)->getJson('/api/news/feed'.$query)->json('data'), 'title');
    }

    public function test_vote_is_stored_with_a_copy_of_the_vector_and_can_be_cleared(): void
    {
        $user = $this->user(7);
        $article = $this->article('a', [1.0]);

        $this->actingAs($user)->putJson("/api/news/articles/{$article->id}/vote", ['direction' => 1])->assertOk();

        $vote = DB::table('news_article_votes')->where('user_id', 7)->first();
        $this->assertSame(1, (int) $vote->direction);
        $this->assertNotNull($vote->vector);

        $this->actingAs($user)->putJson("/api/news/articles/{$article->id}/vote", ['direction' => 0])->assertUnprocessable();
        $this->actingAs($user)->deleteJson("/api/news/articles/{$article->id}/vote")->assertNoContent();
        $this->assertSame(0, DB::table('news_article_votes')->count());
    }

    public function test_voting_requires_login(): void
    {
        $article = $this->article('a', [1.0]);

        $this->putJson("/api/news/articles/{$article->id}/vote", ['direction' => 1])->assertUnauthorized();
    }

    public function test_vote_survives_the_article_being_pruned(): void
    {
        $user = $this->user(7);
        $article = $this->article('a', [1.0]);
        $this->actingAs($user)->putJson("/api/news/articles/{$article->id}/vote", ['direction' => 1]);

        $article->delete();

        $vote = DB::table('news_article_votes')->first();
        $this->assertNull($vote->news_article_id);
        $this->assertNotNull($vote->vector);
    }

    public function test_feed_ranks_by_the_users_taste_once_they_have_enough_votes(): void
    {
        $user = $this->user(7);

        foreach (range(1, 6) as $i) {
            $liked = $this->article("liked{$i}", [1.0, 0.1 * $i], 600);
            $this->actingAs($user)->putJson("/api/news/articles/{$liked->id}/vote", ['direction' => 1]);
        }
        foreach (range(1, 4) as $i) {
            $disliked = $this->article("disliked{$i}", [0.0, 1.0], 600);
            $this->actingAs($user)->putJson("/api/news/articles/{$disliked->id}/vote", ['direction' => -1]);
        }

        // Same age; only the topic differs. The "dislike" one is even newer.
        $this->article('like-topic', [1.0, 0.2], 120);
        $this->article('dislike-topic', [0.0, 1.0], 100);

        $titles = $this->feedTitles($user);

        $this->assertLessThan(array_search('dislike-topic', $titles), array_search('like-topic', $titles));
        $this->assertSame(
            ['dislike-topic', 'like-topic'],
            array_slice($this->feedTitles($user, '?sort=latest'), 0, 2),
        );
    }

    public function test_below_the_vote_threshold_ranking_is_unchanged(): void
    {
        $user = $this->user(7);
        $liked = $this->article('liked', [1.0], 600);
        $this->actingAs($user)->putJson("/api/news/articles/{$liked->id}/vote", ['direction' => 1]);
        $this->article('like-topic', [1.0], 120);
        $this->article('other', [0.0, 1.0], 100);

        $this->assertSame(['other', 'like-topic'], array_slice($this->feedTitles($user), 0, 2));
    }

    public function test_one_users_votes_never_affect_another_users_profile_or_feed(): void
    {
        $alice = $this->user(7);
        $bob = $this->user(8);

        foreach (range(1, InterestProfileService::MIN_VOTES) as $i) {
            $a = $this->article("x{$i}", [1.0], 600);
            $this->actingAs($alice)->putJson("/api/news/articles/{$a->id}/vote", ['direction' => 1]);
        }
        $this->article('like-topic', [1.0], 120);
        $this->article('other', [0.0, 1.0], 100);

        $this->assertSame('like-topic', $this->feedTitles($alice)[0]);
        $this->assertSame('other', $this->feedTitles($bob)[0]);
        $this->assertSame(0, DB::table('user_interest_profiles')->where('user_id', 8)->count());
        $bobsView = collect($this->actingAs($bob)->getJson('/api/news/feed?limit=100')->json('data'));
        $this->assertNull($bobsView->firstWhere('title', 'x1')['viewer_vote']);
    }

    public function test_feed_reports_the_viewers_vote(): void
    {
        $user = $this->user(7);
        $article = $this->article('a', [1.0]);
        $this->actingAs($user)->putJson("/api/news/articles/{$article->id}/vote", ['direction' => -1]);

        $this->assertSame(-1, $this->actingAs($user)->getJson('/api/news/feed')->json('data.0.viewer_vote'));
    }

    public function test_embed_command_embeds_new_articles_and_backfills_earlier_votes(): void
    {
        $user = $this->user(7);
        $article = NewsArticle::create([
            'news_source_id' => $this->source->id, 'guid' => 'g', 'title' => 'T', 'url' => 'https://s.test/t', 'published_at' => now(),
        ]);
        $this->actingAs($user)->putJson("/api/news/articles/{$article->id}/vote", ['direction' => 1]);
        $this->assertNull(DB::table('news_article_votes')->value('vector'));

        $vector = VectorMath::normalize([1.0, ...array_fill(0, Embedding::DIMENSIONS - 1, 0.0)]);
        $this->mock(\App\Services\Interest\ArticleEmbedder::class)
            ->shouldReceive('embedArticles')->once()->andReturn([$article->id => $vector]);

        $this->artisan('news:embed')->assertSuccessful();

        $this->assertSame(1, DB::table('news_article_embeddings')->count());
        $this->assertNotNull(DB::table('news_article_votes')->value('vector'));
        $this->assertSame(1, (int) DB::table('user_interest_profiles')->where('user_id', 7)->value('positive_count'));
    }
}
