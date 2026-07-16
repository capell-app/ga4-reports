<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class PruneGA4ReportsSyncRunsAction
{
    use AsFake;
    use AsObject;

    public function handle(?int $retentionDays = null): int
    {
        $configuredRetentionDays = config('capell-ga4-reports.sync_run_retention_days', 90);
        $retentionDays ??= is_numeric($configuredRetentionDays) ? (int) $configuredRetentionDays : 90;

        $deleted = GA4ReportsSyncRun::query()
            ->whereNotNull('finished_at')
            ->where('finished_at', '<', now()->subDays(max(1, $retentionDays)))
            ->delete();

        return is_int($deleted) ? $deleted : 0;
    }
}
