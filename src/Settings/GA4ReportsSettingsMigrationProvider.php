<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Settings;

final class GA4ReportsSettingsMigrationProvider
{
    /**
     * @return array<int, string>
     */
    public function getSettingMigrations(): array
    {
        return [
            '2026_05_10_190853_01_create_ga4_reports_settings',
            '2026_10_02_000001_add_ga4_reports_sync_cron',
            '2026_12_30_000001_add_ga4_reports_service_account_key',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function migrations(): array
    {
        return $this->getSettingMigrations();
    }

    public function path(): string
    {
        return dirname(__DIR__, 2) . '/database/settings';
    }
}
