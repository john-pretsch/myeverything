<?php

namespace App\Services\Interest;

use App\Models\NewsArticle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/** Embeds articles with the local Python sidecar (embedder/embed.py, ONNX on CPU). */
class ArticleEmbedder
{
    private const MAX_TEXT_CHARS = 1000;

    /**
     * @param  Collection<int, NewsArticle>  $articles
     * @return array<int, list<float>> unit vectors keyed by article id
     */
    public function embedArticles(Collection $articles): array
    {
        if ($articles->isEmpty()) {
            return [];
        }

        $texts = $articles
            ->map(fn (NewsArticle $a) => mb_substr(trim($a->title.'. '.($a->summary ?? '')), 0, self::MAX_TEXT_CHARS))
            ->values()
            ->all();

        $result = Process::path(base_path())
            ->timeout(900)
            ->input(json_encode($texts))
            ->run([
                'nice', '-n', '19',
                storage_path('embedder/venv/bin/python'),
                base_path('embedder/embed.py'),
            ]);

        if ($result->failed()) {
            throw new RuntimeException('Embedding sidecar failed: '.mb_substr($result->errorOutput(), -500));
        }

        $vectors = json_decode($result->output(), true);

        if (! is_array($vectors) || count($vectors) !== count($texts)) {
            throw new RuntimeException('Embedding sidecar returned an unexpected response.');
        }

        return array_combine($articles->pluck('id')->all(), $vectors);
    }
}
