<?php

declare(strict_types=1);

use Capell\Admin\Contracts\DashboardSettingsContributor;
use Capell\Admin\Enums\DashboardEnum;
use Capell\Admin\Enums\DashboardWidgetSectionEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\Extensions\ExtensionPageRegistry;
use Capell\Core\Support\Settings\SettingsSchemaRegistry;
use Capell\GA4Reports\Actions\BuildGA4ReportsWindowAction;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Filament\Pages\GA4ReportsPage;
use Capell\GA4Reports\Filament\Settings\Contributors\GA4ReportsDashboardSettingsContributor;
use Capell\GA4Reports\Filament\Settings\GA4ReportsSettingsSchema;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsOverviewStatsFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsSetupStatusFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTopPagesFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTopPagesTableFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTrafficTrendFilamentWidget;
use Capell\GA4Reports\Models\GA4ReportsDailyMetric;
use Capell\GA4Reports\Models\GA4ReportsPageMetric;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Capell\GA4Reports\Support\GA4ReportsDashboardCache;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Livewire\Livewire;

uses(GA4ReportsTestCase::class, CreatesAdminUser::class);

function configureGA4ReportsFilamentSettings(): void
{
    $settings = new GA4ReportsSettings;
    $settings->enabled = true;
    $settings->property_id = '123456789';
    $settings->credentials_path = '/tmp/ga4-reports.json';
    $settings->sync_days = 30;
    $settings->sync_cron = '0 2 * * *';
    $settings->route_slug = 'ga4-reports';

    app()->instance(GA4ReportsSettings::class, $settings);
}

it('exposes GA4 dashboard settings keys with translated labels', function (): void {
    $entries = (new GA4ReportsDashboardSettingsContributor)->settingsKeys();

    expect(collect($entries)->pluck('key')->all())->toBe([
        'ga4_reports_overview',
        'ga4_reports_traffic_trend',
        'ga4_reports_top_pages',
        'ga4_reports_sync_status',
    ]);

    foreach ($entries as $entry) {
        expect($entry['label'])->toBeString()->not->toBe('')
            ->and(str_contains($entry['label'], 'capell-ga4-reports::'))->toBeFalse()
            ->and($entry['group'])->toBeString()->not->toBe('')
            // Dashboard settings list analytics widgets under Marketing, not Content.
            ->and($entry['section'] ?? null)->toBe(DashboardWidgetSectionEnum::Marketing);
    }
});

it('registers GA4 dashboard widgets and settings contributor', function (): void {
    $contributors = collect(app()->tagged(DashboardSettingsContributor::TAG))
        ->map(fn (DashboardSettingsContributor $contributor): string => $contributor::class);

    expect($contributors)->toContain(GA4ReportsDashboardSettingsContributor::class)
        ->and(CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::Main))
        ->toContain(GA4ReportsTrafficTrendFilamentWidget::class)
        ->toContain(GA4ReportsTopPagesFilamentWidget::class)
        ->toContain(GA4ReportsSetupStatusFilamentWidget::class);

    expect(CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::MarketingStudio))
        ->toContain(GA4ReportsTrafficTrendFilamentWidget::class)
        ->toContain(GA4ReportsTopPagesFilamentWidget::class)
        ->toContain(GA4ReportsSetupStatusFilamentWidget::class);

    expect(collect(CapellAdmin::getOverviewStats(false))->pluck('key')->all())
        ->toContain('ga4_reports_overview')
        ->toContain('ga4_reports_overview.sessions')
        ->toContain('ga4_reports_overview.engagement_rate');
});

it('schedules syncs at the configured cadence and prunes daily', function (): void {
    InstalledRuntimeState::run(function (): void {
        $app = InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('ga4-reports'), true);
        configureGA4ReportsFilamentSettings();
        $settings = $app->make(GA4ReportsSettings::class);
        $settings->sync_cron = '*/17 * * * *';

        $schedule = $app->make(Schedule::class);
        $sync = collect($schedule->events())->first(fn ($event): bool => str_contains((string) $event->command, 'capell:ga4-reports-sync'));
        $prune = collect($schedule->events())->first(fn ($event): bool => str_contains((string) $event->command, 'capell:ga4-reports-prune'));
        expect($sync?->expression)->toBe('*/17 * * * *')
            ->and($prune?->expression)->toBe('0 0 * * *');
    });
});

it('keeps the schedule of the whole site running when the stored sync schedule is not one', function (): void {
    InstalledRuntimeState::run(function (): void {
        $app = InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('ga4-reports'), true);
        configureGA4ReportsFilamentSettings();
        $app->make(GA4ReportsSettings::class)->sync_cron = 'every night';

        $schedule = $app->make(Schedule::class);

        // Laravel asks every task whether it is due; one unreadable word used to stop them all here.
        $schedule->dueEvents($app);

        expect(collect($schedule->events())->contains(
            fn ($event): bool => str_contains((string) $event->command, 'capell:ga4-reports-sync'),
        ))->toBeTrue();
    });
});

// Wednesday 6 May 2026: this week has two synced days (Monday and Tuesday), not seven.
it('resolves registered overview stats against the dashboard default date range', function (): void {
    configureGA4ReportsFilamentSettings();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-06 12:00:00'));

    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-05-05',
        'total_users' => 8,
        'sessions' => 12,
        'screen_page_views' => 30,
        'engaged_sessions' => 9,
        'average_session_duration' => 40,
        'event_count' => 60,
        'conversions' => 2,
    ]);

    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-04-21',
        'total_users' => 800,
        'sessions' => 1200,
        'screen_page_views' => 3000,
        'engaged_sessions' => 900,
        'average_session_duration' => 40,
        'event_count' => 6000,
        'conversions' => 200,
    ]);

    $sessions = collect(CapellAdmin::getOverviewStats(false))
        ->firstWhere('key', 'ga4_reports_overview.sessions');

    expect($sessions?->value)->toBe(__('capell-ga4-reports::widgets.partial_value', ['value' => '12', 'observed' => 1, 'expected' => 2]));
});

it('registers GA4 extension pages and settings schema metadata', function (): void {
    $settingsRegistry = resolve(SettingsSchemaRegistry::class);

    expect(resolve(ExtensionPageRegistry::class)->pagesForPackage('capell-app/ga4-reports'))
        ->toContain(GA4ReportsPage::class)
        ->and($settingsRegistry->getSettingsClass('ga4_reports'))->toBe(GA4ReportsSettings::class)
        ->and($settingsRegistry->getSchemas('ga4_reports'))->toContain(GA4ReportsSettingsSchema::class)
        ->and($settingsRegistry->getMetadata('ga4_reports')?->packageName)->toBe('capell-app/ga4-reports');
});

it('uses translated page labels, and keeps its address whatever an older setting says', function (): void {
    configureGA4ReportsFilamentSettings();
    // With saved routes, an address from the settings took every admin screen down until they were cleared.
    resolve(GA4ReportsSettings::class)->route_slug = 'numbers';

    expect(GA4ReportsPage::getSlug())->toBe('ga4-reports')
        ->and(GA4ReportsPage::getNavigationLabel())->toBe('GA4 Reports')
        ->and(GA4ReportsPage::getNavigationGroup())->toBe(NavigationGroupEnum::Reports)
        ->and(GA4ReportsPage::getNavigationSort())->toBe(2)
        ->and((new GA4ReportsPage)->getTitle())->toBe('GA4 Reports');
});

it('renders GA4 dashboard widgets with empty and seeded data', function (string $widgetClass): void {
    $this->actingAsAdmin();

    configureGA4ReportsFilamentSettings();

    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => now()->subDay()->toDateString(),
        'total_users' => 8,
        'sessions' => 12,
        'screen_page_views' => 24,
        'engaged_sessions' => 9,
        'engagement_rate' => 0.75,
        'average_session_duration' => 44,
        'event_count' => 50,
        'conversions' => 2,
    ]);
    GA4ReportsPageMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => now()->subDay()->toDateString(),
        'page_path' => '/about',
        'page_title' => 'About',
        'total_users' => 8,
        'sessions' => 12,
        'screen_page_views' => 24,
        'event_count' => 50,
        'conversions' => 2,
    ]);

    Livewire::test($widgetClass)->assertOk();
})->with([
    GA4ReportsOverviewStatsFilamentWidget::class,
    GA4ReportsTrafficTrendFilamentWidget::class,
    GA4ReportsTopPagesFilamentWidget::class,
    GA4ReportsTopPagesTableFilamentWidget::class,
    GA4ReportsSetupStatusFilamentWidget::class,
]);

it('surfaces stored event count and average session duration in overview stats', function (): void {
    $this->actingAsAdmin();

    configureGA4ReportsFilamentSettings();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-06 12:00:00'));

    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-05-05',
        'total_users' => 8,
        'sessions' => 12,
        'screen_page_views' => 24,
        'engaged_sessions' => 9,
        'engagement_rate' => 0.75,
        'average_session_duration' => 44,
        'event_count' => 50,
        'conversions' => 2,
    ]);

    Livewire::test(GA4ReportsOverviewStatsFilamentWidget::class)
        ->assertOk()
        ->assertSee('Events')
        ->assertSee('50')
        ->assertSee('Avg. session duration')
        ->assertSee('44.0s');

    CarbonImmutable::setTestNow();
});

it('reports service account credential readiness without exposing the path', function (): void {
    $this->actingAsAdmin();

    $credentialsPath = tempnam(sys_get_temp_dir(), 'ga4-reports-settings-');
    expect($credentialsPath)->toBeString();

    file_put_contents($credentialsPath, json_encode([
        'client_email' => 'ga4-reports@example.test',
        'private_key' => 'fake-service-account-private-key',
    ], JSON_THROW_ON_ERROR));

    configureGA4ReportsFilamentSettings();

    /** @var GA4ReportsSettings $settings */
    $settings = resolve(GA4ReportsSettings::class);
    $settings->credentials_path = $credentialsPath;

    try {
        Livewire::test(GA4ReportsSetupStatusFilamentWidget::class)
            ->assertOk()
            ->assertSee(__('capell-ga4-reports::settings.credentials_path_valid'))
            ->assertDontSee($credentialsPath);
    } finally {
        unlink($credentialsPath);
    }
});

it('distinguishes unavailable GA4 observations in overview and setup', function (string $state): void {
    $this->actingAsAdmin();
    configureGA4ReportsFilamentSettings();
    $settings = resolve(GA4ReportsSettings::class);
    $settings->enabled = $state !== 'disabled';
    if ($state === 'connect') {
        $settings->property_id = '';
    }

    if (in_array($state, ['failed', 'empty'], true)) {
        GA4ReportsSyncRun::query()->create([
            'property_id' => '123456789', 'status' => $state === 'failed' ? 'failed' : 'succeeded',
            'window_start' => now()->subDays(30), 'window_end' => now()->subDay(),
            'started_at' => now(), 'finished_at' => now(),
        ]);
    }

    $overview = Livewire::test(GA4ReportsOverviewStatsFilamentWidget::class, ['dashboardPeriod' => 'last_30_days']);
    $record = ga4OverviewSessionRecord($overview->instance());
    expect($record['value'])->toBe('—')
        ->and($record['comparison'])->toBe(__('capell-ga4-reports::widgets.comparison_unavailable'));
    $overview->assertSee(__('capell-ga4-reports::widgets.observation_' . $state));
    Livewire::test(GA4ReportsSetupStatusFilamentWidget::class, ['dashboardPeriod' => 'last_30_days'])->assertSee(__('capell-ga4-reports::widgets.observation_' . $state));
})->with(['disabled', 'connect', 'never_synced', 'failed', 'empty']);

it('preserves measured zero and gates comparisons on complete coverage of both periods', function (): void {
    $this->actingAsAdmin();
    configureGA4ReportsFilamentSettings();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-06 12:00:00'));

    // Today has no synced data yet, so a window ending today is a period still in progress.
    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789', 'metric_date' => now()->toDateString(),
        'sessions' => 0, 'total_users' => 0, 'screen_page_views' => 0, 'event_count' => 0, 'conversions' => 0,
    ]);
    $record = ga4OverviewSessionRecord(Livewire::test(GA4ReportsOverviewStatsFilamentWidget::class, ['dashboardPeriod' => 'today'])->instance());
    expect($record['value'])->toBe('—')
        ->and($record['comparison'])->toBe(__('capell-ga4-reports::widgets.comparison_unavailable'));

    // The default range is the 30 finished days to yesterday; the 30 days before it make the comparison.
    foreach (range(1, 60) as $daysAgo) {
        if ($daysAgo === 45) {
            continue;
        }

        GA4ReportsDailyMetric::query()->create([
            'property_id' => '123456789', 'metric_date' => now()->subDays($daysAgo)->toDateString(),
            'sessions' => 10, 'total_users' => 5, 'screen_page_views' => 20, 'event_count' => 30, 'conversions' => 1,
        ]);
    }
    $record = ga4OverviewSessionRecord(Livewire::test(GA4ReportsOverviewStatsFilamentWidget::class, ['dashboardPeriod' => 'last_30_days'])->instance());
    expect($record['comparison'])->toBe(__('capell-ga4-reports::widgets.comparison_unavailable'));

    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789', 'metric_date' => now()->subDays(45)->toDateString(),
        'sessions' => 10, 'total_users' => 5, 'screen_page_views' => 20, 'event_count' => 30, 'conversions' => 1,
    ]);
    $window = BuildGA4ReportsWindowAction::run();
    throw_unless($window instanceof GA4ReportsWindowData, RuntimeException::class);
    GA4ReportsDashboardCache::flushForWindow($window);
    $record = ga4OverviewSessionRecord(Livewire::test(GA4ReportsOverviewStatsFilamentWidget::class, ['dashboardPeriod' => 'last_30_days'])->instance());
    expect($record['value'])->toBe('300')
        ->and($record['comparison'])->toBe('+0.0%');
});

it('has figures on the report page on a Monday, and does not ask for a sync that cannot help', function (): void {
    $this->actingAsAdmin();
    configureGA4ReportsFilamentSettings();
    // Monday 4 May 2026: no day of this week has finished.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-04 12:00:00'));

    GA4ReportsDailyMetric::query()->create(['property_id' => '123456789', 'metric_date' => '2026-05-03', 'sessions' => 12]);
    GA4ReportsSyncRun::query()->create([
        'property_id' => '123456789', 'status' => 'succeeded', 'window_start' => '2026-04-04', 'window_end' => '2026-05-03',
        'started_at' => now(), 'finished_at' => now(),
    ]);

    $onThePage = ga4OverviewSessionRecord(Livewire::test(
        GA4ReportsOverviewStatsFilamentWidget::class,
        (new GA4ReportsPage)->getWidgetData(),
    )->instance());

    expect($onThePage['value'])->toBe('12');

    Livewire::test(GA4ReportsOverviewStatsFilamentWidget::class, ['dashboardPeriod' => 'this_week'])
        ->assertSee(__('capell-ga4-reports::widgets.observation_pending'))
        ->assertDontSee(__('capell-ga4-reports::widgets.observation_empty'));

    CarbonImmutable::setTestNow();
});

it('shows no data rather than a first-sync prompt when only another period has imported observations', function (): void {
    $this->actingAsAdmin();
    configureGA4ReportsFilamentSettings();
    GA4ReportsDailyMetric::query()->create(['property_id' => '123456789', 'metric_date' => now()->subDay()->toDateString(), 'sessions' => 10]);
    GA4ReportsSyncRun::query()->create([
        'property_id' => 'another-property', 'status' => 'failed', 'window_start' => now()->subDay(), 'window_end' => now(), 'started_at' => now(),
    ]);
    Livewire::test(GA4ReportsOverviewStatsFilamentWidget::class, ['dashboardPeriod' => 'today'])
        ->assertSee(__('capell-ga4-reports::widgets.observation_empty'));
    Livewire::test(GA4ReportsSetupStatusFilamentWidget::class, ['dashboardPeriod' => 'today'])
        ->assertSee(__('capell-ga4-reports::widgets.observation_empty'));
});

/** @return array<string, mixed> */
function ga4OverviewSessionRecord(mixed $widget): array
{
    throw_unless($widget instanceof GA4ReportsOverviewStatsFilamentWidget, RuntimeException::class);
    $records = $widget->getTableRecords();
    throw_unless($records instanceof Collection, RuntimeException::class);
    $record = $records->firstWhere('id', 'sessions');
    throw_unless(is_array($record), RuntimeException::class);

    return capell_string_keyed_array($record);
}
