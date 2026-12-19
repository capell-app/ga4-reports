<?php

declare(strict_types=1);

use Capell\GA4Reports\Actions\BuildTopGA4ReportsPagesAction;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Models\GA4ReportsPageMetric;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

uses(GA4ReportsTestCase::class);

afterEach(function (): void {
    DB::connection()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
});

// MariaDB returns SUM() as a decimal string. Stringified fetches make SQLite do the same, so this fails without the cast.
it('builds top pages with integer totals summed across days', function (): void {
    DB::connection()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);

    foreach (['2026-05-03', '2026-05-04'] as $day) {
        GA4ReportsPageMetric::query()->create([
            'property_id' => '123456789',
            'metric_date' => $day,
            'page_path' => '/about',
            'page_title' => 'About',
            'total_users' => 4,
            'sessions' => 10,
            'screen_page_views' => 15,
            'event_count' => 30,
            'conversions' => 1,
        ]);
    }

    $topPages = BuildTopGA4ReportsPagesAction::run(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-03'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    ));

    expect($topPages)->toHaveCount(1)
        ->and($topPages[0]->screenPageViews)->toBe(30)
        ->and($topPages[0]->sessions)->toBe(20)
        ->and($topPages[0]->totalUsers)->toBe(8)
        ->and($topPages[0]->conversions)->toBe(2);
});

it('leaves later tests with native integer fetches', function (): void {
    expect(DB::scalar('select 1'))->toBe(1);
});
