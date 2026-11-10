<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/capell-ga4-reports.php', 'capell-ga4-reports');

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/ga4-reports', __DIR__ . '/../../database/migrations', [
                '2026_05_10_190852_01_create_ga4_reports_daily_metrics_table' => Config::string('capell-ga4-reports.tables.daily_metrics', 'ga4_reports_daily_metrics'),
                '2026_05_10_190852_02_create_ga4_reports_page_metrics_table' => Config::string('capell-ga4-reports.tables.page_metrics', 'ga4_reports_page_metrics'),
                '2026_05_10_190852_03_create_ga4_reports_sync_runs_table' => Config::string('capell-ga4-reports.tables.sync_runs', 'ga4_reports_sync_runs'),
            ]);
        });
    }
}
