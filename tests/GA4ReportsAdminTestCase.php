<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Tests;

use Capell\Core\Actions\RuntimeRefresh\RefreshInstalledPackageRuntimeAction;
use Capell\Core\Facades\CapellCore;
use Capell\GA4Reports\Providers\GA4ReportsServiceProvider;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Capell\Tests\Support\ManifestProviders;
use Override;

/** The whole admin panel with GA4 Reports installed, for what a person sees and may open there. */
abstract class GA4ReportsAdminTestCase extends PackagesTestCase
{
    use CreatesAdminUser;

    /** @return class-string[] */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...parent::getPackageProviders($app), ...ManifestProviders::for('ga4-reports')];
    }

    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        CapellCore::forcePackageInstalled(GA4ReportsServiceProvider::$packageName);
        $app->booted(static function (): void {
            RefreshInstalledPackageRuntimeAction::run(CapellCore::getPackage(GA4ReportsServiceProvider::$packageName));
        });
    }
}
