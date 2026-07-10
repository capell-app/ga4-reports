<?php

declare(strict_types=1);

use Capell\GA4Reports\Actions\PruneGA4ReportsSyncRunsAction;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;

uses(GA4ReportsTestCase::class);

it('prunes finished sync runs outside retention without deleting running syncs', function (): void {
    $stale = GA4ReportsSyncRun::query()->create([
        'property_id' => 'properties/123',
        'status' => 'completed',
        'window_start' => now()->subDays(120)->toDateString(),
        'window_end' => now()->subDays(91)->toDateString(),
        'started_at' => now()->subDays(91),
        'finished_at' => now()->subDays(91),
    ]);
    $running = GA4ReportsSyncRun::query()->create([
        'property_id' => 'properties/123',
        'status' => 'running',
        'window_start' => now()->subDays(120)->toDateString(),
        'window_end' => now()->subDays(91)->toDateString(),
        'started_at' => now()->subDays(91),
    ]);

    expect(PruneGA4ReportsSyncRunsAction::run(90))->toBe(1)
        ->and(GA4ReportsSyncRun::query()->find($stale->getKey()))->toBeNull()
        ->and(GA4ReportsSyncRun::query()->find($running->getKey()))->not->toBeNull();
});
