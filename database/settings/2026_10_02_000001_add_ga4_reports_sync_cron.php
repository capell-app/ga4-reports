<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    #[Override]
    public function up(): void
    {
        // A class default can load without a row, but Settings::save refuses
        // default-only properties. Persist the scheduler field for older installs.
        if (! $this->migrator->exists('ga4_reports.sync_cron')) {
            $this->migrator->add('ga4_reports.sync_cron', '0 2 * * *');
        }
    }
};
