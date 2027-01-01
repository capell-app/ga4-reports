<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    #[Override]
    public function up(): void
    {
        // Nothing needs no encryption: the first key an owner saves is encrypted by the settings class.
        if (! $this->migrator->exists('ga4_reports.service_account_key')) {
            $this->migrator->add('ga4_reports.service_account_key');
        }
    }
};
