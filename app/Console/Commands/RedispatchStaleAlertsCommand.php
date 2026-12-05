<?php

namespace App\Console\Commands;

use App\Jobs\DeliverAlertJob;
use App\Repositories\Contracts\AlertRepositoryInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Outbox-style safety net: re-queues delivery for alerts still pending
 * after `alerts.stale_after_minutes`, e.g. when a process died between the
 * alert's commit and its dispatch. DeliverAlertJob is unique per alert and
 * skips alerts that are no longer pending, so re-queuing is harmless.
 */
class RedispatchStaleAlertsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'alerts:redispatch-stale {--limit=500 : Most alerts to re-queue in one run}';

    /**
     * @var string
     */
    protected $description = 'Re-queue delivery for alerts that are still pending after a few minutes';

    public function handle(AlertRepositoryInterface $alerts): int
    {
        $staleBefore = now()->subMinutes((int) config('alerts.stale_after_minutes'));
        $alertIds = $alerts->stalePendingIds($staleBefore, max(1, (int) $this->option('limit')));

        foreach ($alertIds as $alertId) {
            DeliverAlertJob::dispatch($alertId);
        }

        if ($alertIds !== []) {
            Log::warning('Re-queued delivery of stale pending alerts', ['alert_ids' => $alertIds]);
        }

        $this->components->info(sprintf('Re-queued %d stale alert(s).', count($alertIds)));

        return self::SUCCESS;
    }
}
