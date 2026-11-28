<?php

namespace App\Console\Commands;

use App\Services\ExpirationSyncService;
use Illuminate\Console\Command;

class SyncExpirationsCommand extends Command
{
    protected $signature = 'app:sync-expirations';

    protected $description = 'Đồng bộ trạng thái hết hạn cho tin tuyển dụng và lịch phỏng vấn đã quá hạn';

    public function handle(ExpirationSyncService $expirationSyncService): int
    {
        $result = $expirationSyncService->syncAll();

        $this->info(sprintf(
            'Synced expirations: %d job(s), %d interview(s).',
            $result['expired_jobs'],
            $result['expired_interviews']
        ));

        return self::SUCCESS;
    }
}
