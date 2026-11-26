<?php

namespace App\Console\Commands;

use App\Services\Interest\Embedding;
use App\Services\Interest\InterestProfileService;
use App\Services\Interest\VectorMath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EvaluateInterestCommand extends Command
{
    protected $signature = 'news:interest-eval {user : SSO user id}';

    protected $description = "Hold-out check of a user's interest profile: built on their older votes, scored on their newest 20%";

    public function handle(): int
    {
        $votes = DB::table('news_article_votes')
            ->where('user_id', (int) $this->argument('user'))
            ->where('model', Embedding::MODEL)
            ->whereNotNull('vector')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['direction', 'vector'])
            ->map(fn ($v) => ['direction' => (int) $v->direction, 'vector' => VectorMath::unpack($v->vector)]);

        $splitAt = (int) floor($votes->count() * 0.8);
        $train = $votes->slice(0, $splitAt);
        $test = $votes->slice($splitAt)->values();

        $positive = VectorMath::centroid($train->where('direction', 1)->pluck('vector')->all());
        $negative = VectorMath::centroid($train->where('direction', -1)->pluck('vector')->all());

        if ($positive === null || $test->where('direction', 1)->isEmpty() || $test->where('direction', -1)->isEmpty()) {
            $this->warn("Not enough votes yet ({$votes->count()} usable): need up- and down-votes in both the older 80% and the newest 20%.");

            return self::SUCCESS;
        }

        $scored = $test->map(fn ($v) => [
            'direction' => $v['direction'],
            'score' => VectorMath::dot($v['vector'], $positive)
                - InterestProfileService::NEGATIVE_WEIGHT * ($negative ? VectorMath::dot($v['vector'], $negative) : 0.0),
        ]);

        $ups = $scored->where('direction', 1)->pluck('score');
        $downs = $scored->where('direction', -1)->pluck('score');

        $wins = 0.0;
        foreach ($ups as $up) {
            foreach ($downs as $down) {
                $wins += $up > $down ? 1.0 : ($up == $down ? 0.5 : 0.0);
            }
        }

        $this->info(sprintf(
            'Trained on %d votes, tested on %d (%d up / %d down): AUC %.3f (0.5 = chance, 1.0 = perfect).',
            $train->count(),
            $test->count(),
            $ups->count(),
            $downs->count(),
            $wins / ($ups->count() * $downs->count()),
        ));

        return self::SUCCESS;
    }
}
