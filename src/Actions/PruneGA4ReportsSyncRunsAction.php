<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Lorisleiva\Actions\Concerns\AsAction;

final class PruneGA4ReportsSyncRunsAction
{
    use AsAction;

    public function handle(?int $retentionDays = null): int
    {
        $retentionDays ??= (int) config('capell-ga4-reports.sync_run_retention_days', 90);

        return GA4ReportsSyncRun::query()
            ->whereNotNull('finished_at')
            ->where('finished_at', '<', now()->subDays(max(1, $retentionDays)))
            ->delete();
    }
}
