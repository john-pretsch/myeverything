<?php

namespace App\Http\Controllers\News;

use App\Http\Controllers\Controller;
use App\Models\NewsArticle;
use App\Services\Interest\InterestProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ArticleVoteController extends Controller
{
    public function store(Request $request, NewsArticle $article, InterestProfileService $profiles): JsonResponse
    {
        $validated = $request->validate(['direction' => ['required', 'integer', 'in:1,-1']]);
        $userId = $request->user()->id;

        // Keep our own copy of the article's vector: the article itself is
        // pruned after 30 days but the vote should keep shaping the profile.
        $embedding = DB::table('news_article_embeddings')->where('news_article_id', $article->id)->first();

        DB::table('news_article_votes')->upsert([[
            'user_id' => $userId,
            'news_article_id' => $article->id,
            'direction' => $validated['direction'],
            'model' => $embedding?->model,
            'vector' => $embedding?->vector,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['user_id', 'news_article_id'], ['direction', 'model', 'vector', 'updated_at']);

        $profiles->recompute($userId);

        return response()->json(['data' => ['article_id' => $article->id, 'direction' => (int) $validated['direction']]]);
    }

    public function destroy(Request $request, NewsArticle $article, InterestProfileService $profiles): Response
    {
        $userId = $request->user()->id;

        DB::table('news_article_votes')
            ->where('user_id', $userId)
            ->where('news_article_id', $article->id)
            ->delete();

        $profiles->recompute($userId);

        return response()->noContent();
    }
}
