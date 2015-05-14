<?php

declare(strict_types=1);

use Capell\GA4Reports\Actions\BuildGA4ReportsDigestAction;
use Capell\GA4Reports\Actions\ExportGA4ReportsDigestCsvAction;
use Capell\GA4Reports\Data\GA4ReportsDigestData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Models\GA4ReportsPageMetric;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Carbon\CarbonImmutable;

uses(GA4ReportsTestCase::class);

it('encodes provider supplied page titles while preserving numeric metrics', function (): void {
    $window = new GA4ReportsWindowData(CarbonImmutable::parse('2026-06-08'), CarbonImmutable::parse('2026-06-09'), '123');
    GA4ReportsPageMetric::query()->create([
        'property_id' => '123', 'metric_date' => '2026-06-08', 'page_path' => '/pricing',
        'page_title' => " \t=1+1", 'screen_page_views' => 20, 'sessions' => 10,
        'total_users' => 5, 'conversions' => 1, 'event_count' => 40,
    ]);
    $digest = BuildGA4ReportsDigestAction::run($window);
    expect($digest)->toBeInstanceOf(GA4ReportsDigestData::class);
    assert($digest instanceof GA4ReportsDigestData);
    $csv = ExportGA4ReportsDigestCsvAction::run($window);
    $rows = array_map(static fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", trim($csv)));
    expect($rows)->toContain(['top_page', '/pricing', '20', '10', '5', '1', "' \t=1+1"])
        ->and($digest->topPages[0]->pageTitle)->toBe(" \t=1+1");
});
