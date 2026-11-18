<?php

declare(strict_types=1);

use Capell\GA4Reports\Data\GA4ReportsTrendPointData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Support\GA4ReportsDashboardCache;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Carbon\CarbonImmutable;
use Illuminate\Cache\TaggableStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

uses(GA4ReportsTestCase::class);

function ga4DashboardCacheWindow(string $startsAt): GA4ReportsWindowData
{
    return new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse($startsAt),
        endsAt: CarbonImmutable::parse('2026-05-10'),
        propertyId: '123456789',
    );
}

/** @return list<GA4ReportsTrendPointData> */
function ga4DashboardCacheTrend(int $sessions): array
{
    return [new GA4ReportsTrendPointData(label: '10 May', screenPageViews: 1, sessions: $sessions, totalUsers: 1)];
}

it('drops cached dashboards for every window when flushing an untagged store', function (string $driver): void {
    $directory = sys_get_temp_dir() . '/ga4-dashboard-cache-' . bin2hex(random_bytes(4));
    config([
        'cache.default' => $driver,
        'cache.stores.file.path' => $directory,
    ]);
    Cache::forgetDriver($driver);

    if ($driver === 'database' && ! Schema::hasTable('cache')) {
        // Laravel's own cache table, as created by `php artisan make:cache-table`.
        Schema::create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration')->index();
        });
    }

    expect(Cache::store()->getStore())->not->toBeInstanceOf(TaggableStore::class);

    $syncedWindow = ga4DashboardCacheWindow('2026-05-04');
    $otherWindow = ga4DashboardCacheWindow('2026-04-11');

    GA4ReportsDashboardCache::rememberTrend($otherWindow, fn (): array => ga4DashboardCacheTrend(1));
    GA4ReportsDashboardCache::rememberTopPages($syncedWindow, 25, fn (): array => []);

    GA4ReportsDashboardCache::flushForWindow($syncedWindow);

    $trend = GA4ReportsDashboardCache::rememberTrend($otherWindow, fn (): array => ga4DashboardCacheTrend(2));
    $rebuiltTopPages = false;
    GA4ReportsDashboardCache::rememberTopPages($syncedWindow, 25, function () use (&$rebuiltTopPages): array {
        $rebuiltTopPages = true;

        return [];
    });

    expect($trend[0]->sessions)->toBe(2)
        ->and($rebuiltTopPages)->toBeTrue();

    if (is_dir($directory)) {
        File::deleteDirectory($directory);
    }
})->with(['file', 'database']);

it('keeps serving cached dashboards until a flush happens', function (): void {
    config(['cache.default' => 'file', 'cache.stores.file.path' => sys_get_temp_dir() . '/ga4-dashboard-cache-' . bin2hex(random_bytes(4))]);
    Cache::forgetDriver('file');
    $window = ga4DashboardCacheWindow('2026-05-04');

    GA4ReportsDashboardCache::rememberTrend($window, fn (): array => ga4DashboardCacheTrend(1));
    $trend = GA4ReportsDashboardCache::rememberTrend($window, fn (): array => ga4DashboardCacheTrend(2));

    expect($trend[0]->sessions)->toBe(1);
});
