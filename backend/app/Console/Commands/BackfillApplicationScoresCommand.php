<?php

namespace App\Console\Commands;

use App\Models\AIMatchResult;
use App\Models\Application;
use App\Models\CVExtraction;
use App\Services\MatchingService;
use Illuminate\Console\Command;

class BackfillApplicationScoresCommand extends Command
{
    protected $signature = 'app:backfill-application-scores {--job_id= : Chỉ tính bù cho một tin tuyển dụng cụ thể}';

    protected $description = 'Tính bù điểm AI Match cho các đơn ứng tuyển cũ chưa có kết quả hoặc điểm đã cũ';

    public function handle(MatchingService $matchingService): int
    {
        $jobId = $this->option('job_id');

        $query = Application::with('job')
            ->orderBy('id');

        if ($jobId !== null && $jobId !== '') {
            $query->where('job_id', (int) $jobId);
        }

        $applications = $query->get();

        $calculated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($applications as $app) {
            if (!$app->job) {
                $skipped++;
                continue;
            }

            $latestExtraction = CVExtraction::with('skills')
                ->where('cv_id', $app->cv_id)
                ->where('review_status', 'confirmed')
                ->latest('confirmed_at')
                ->first();

            if (!$latestExtraction) {
                $skipped++;
                continue;
            }

            $latestMatch = AIMatchResult::where('cv_id', $app->cv_id)
                ->where('job_id', $app->job_id)
                ->latest('computed_at')
                ->latest('id')
                ->first();

            if ($latestMatch && !$matchingService->isResultStale($latestMatch, $latestExtraction, $app->job)) {
                $skipped++;
                continue;
            }

            try {
                $matchingService->calculate($app->cv_id, $app->job_id, $app->id);
                $calculated++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("Application #{$app->id} failed: {$e->getMessage()}");
            }
        }

        $this->info("Backfill complete: calculated={$calculated}, skipped={$skipped}, failed={$failed}.");

        return $failed > 0 && $calculated === 0 ? self::FAILURE : self::SUCCESS;
    }
}
