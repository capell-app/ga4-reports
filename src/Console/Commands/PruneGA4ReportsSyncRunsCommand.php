<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Console\Commands;

use Capell\GA4Reports\Actions\PruneGA4ReportsSyncRunsAction;
use Illuminate\Console\Command;

final class PruneGA4ReportsSyncRunsCommand extends Command
{
    protected $signature = 'capell:ga4-reports-prune';

    protected $description = 'Prune expired GA4 Reports sync-run history.';

    public function handle(): int
    {
        $count = PruneGA4ReportsSyncRunsAction::run();
        $this->components->info((string) __('capell-ga4-reports::sync.retention_pruned', [
            'count' => $count,
        ]));

        return self::SUCCESS;
    }
}
