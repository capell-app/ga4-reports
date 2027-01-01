<?php

declare(strict_types=1);

use Capell\GA4Reports\Actions\BuildGA4ReportsDigestAction;
use Capell\GA4Reports\Actions\BuildGA4ReportsOverviewAction;
use Capell\GA4Reports\Actions\BuildGA4ReportsTrendAction;
use Capell\GA4Reports\Actions\BuildTopGA4ReportsPagesAction;
use Capell\GA4Reports\Actions\ExportGA4ReportsDigestCsvAction;
use Capell\GA4Reports\Actions\PersistGA4ReportsDailyMetricAction;
use Capell\GA4Reports\Actions\PersistGA4ReportsPageMetricAction;
use Capell\GA4Reports\Actions\SyncGA4ReportsMetricsAction;
use Capell\GA4Reports\Contracts\GA4ReportsDataClientInterface;
use Capell\GA4Reports\Data\GA4ReportsDailyMetricData;
use Capell\GA4Reports\Data\GA4ReportsPageMetricData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Models\GA4ReportsDailyMetric;
use Capell\GA4Reports\Models\GA4ReportsPageMetric;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Capell\GA4Reports\Support\Insights\TellsWhenPageMetricsWereCut;
use Capell\GA4Reports\Tests\Fakes\FakeGA4ReportsDataClient;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;

uses(GA4ReportsTestCase::class);

function configureGA4ReportsSettings(): void
{
    $settings = new GA4ReportsSettings;
    $settings->enabled = true;
    $settings->property_id = '123456789';
    $settings->credentials_path = '/tmp/ga4-reports.json';
    $settings->sync_days = 2;
    $settings->route_slug = 'ga4-reports';

    app()->instance(GA4ReportsSettings::class, $settings);
}

/**
 * @return list<list<string>>
 */
function ga4ReportsCsvRows(string $csv): array
{
    $rows = [];

    foreach (explode("\n", trim($csv)) as $row) {
        $fields = [];

        foreach (str_getcsv($row) as $field) {
            $fields[] = $field ?? '';
        }

        $rows[] = $fields;
    }

    return $rows;
}

it('syncs the period before the window too, so the dashboard can compare the two', function (): void {
    Date::setTestNow(Date::create(2026, 5, 5, 12, 0, 0));
    configureGA4ReportsSettings();
    $client = new FakeGA4ReportsDataClient(configured: true);
    app()->instance(GA4ReportsDataClientInterface::class, $client);

    SyncGA4ReportsMetricsAction::run();
    Date::setTestNow();

    // sync_days is 2: the window is 3 and 4 May, and the comparison period is 1 and 2 May.
    expect($client->requestedDailyWindows)->toHaveCount(1)
        ->and($client->requestedDailyWindows[0]->startsAt->toDateString())->toBe('2026-05-01')
        ->and($client->requestedDailyWindows[0]->endsAt->toDateString())->toBe('2026-05-04');
});

it('syncs GA4 metrics idempotently into local reporting tables', function (): void {
    Date::setTestNow(Date::create(2026, 5, 5, 12, 0, 0));
    configureGA4ReportsSettings();

    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(
        configured: true,
        dailyMetrics: [
            new GA4ReportsDailyMetricData(
                propertyId: '123456789',
                metricDate: CarbonImmutable::parse('2026-05-04'),
                totalUsers: 10,
                sessions: 20,
                screenPageViews: 30,
                engagedSessions: 15,
                engagementRate: 0.75,
                averageSessionDuration: 42.5,
                eventCount: 80,
                conversions: 4,
            ),
        ],
        pageMetrics: [
            new GA4ReportsPageMetricData(
                propertyId: '123456789',
                metricDate: CarbonImmutable::parse('2026-05-04'),
                pagePath: '/about',
                pageTitle: 'About',
                totalUsers: 8,
                sessions: 12,
                screenPageViews: 22,
                eventCount: 40,
                conversions: 2,
            ),
        ],
    ));

    $firstResult = SyncGA4ReportsMetricsAction::run();
    $secondResult = SyncGA4ReportsMetricsAction::run();

    Date::setTestNow();

    expect($firstResult->synced)->toBeTrue()
        ->and($secondResult->synced)->toBeTrue()
        ->and(GA4ReportsDailyMetric::query()->count())->toBe(1)
        ->and(GA4ReportsPageMetric::query()->count())->toBe(1)
        ->and(GA4ReportsSyncRun::query()->where('status', 'succeeded')->count())->toBe(2)
        ->and(GA4ReportsDailyMetric::query()->first()?->screen_page_views)->toBe(30)
        ->and(GA4ReportsPageMetric::query()->first()?->page_path)->toBe('/about');
});

it('replaces the period it fetched, and keeps the days before it', function (): void {
    Date::setTestNow(Date::create(2026, 5, 5, 12, 0, 0));
    configureGA4ReportsSettings();

    foreach (['2026-05-04' => '/pricing?from=advert', '2026-04-01' => '/old-news'] as $day => $path) {
        GA4ReportsPageMetric::query()->create([
            'property_id' => '123456789',
            'metric_date' => $day,
            'page_path' => $path,
            'screen_page_views' => 9,
        ]);
    }

    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(
        configured: true,
        pageMetrics: [
            new GA4ReportsPageMetricData(
                propertyId: '123456789',
                metricDate: CarbonImmutable::parse('2026-05-04'),
                pagePath: '/pricing',
                pageTitle: 'Pricing',
                totalUsers: 8,
                sessions: 12,
                screenPageViews: 31,
                eventCount: 40,
                conversions: 2,
            ),
        ],
    ));

    SyncGA4ReportsMetricsAction::run();
    Date::setTestNow();

    // The views of the advert address are part of the 31 now: listed as well, they would count twice.
    expect(GA4ReportsPageMetric::query()->orderBy('page_path')->pluck('page_path')->all())->toBe(['/old-news', '/pricing']);
});

it('keeps the quiet pages when Google has more rows than one sync fetches', function (): void {
    // Bug caught: the sync deleted the whole period and wrote back only the most viewed rows.
    Date::setTestNow(Date::create(2026, 5, 5, 12, 0, 0));
    configureGA4ReportsSettings();
    GA4ReportsPageMetric::query()->create(['property_id' => '123456789', 'metric_date' => '2026-05-04', 'page_path' => '/quiet', 'screen_page_views' => 1]);
    $busy = new GA4ReportsPageMetricData(propertyId: '123456789', metricDate: CarbonImmutable::parse('2026-05-04'), pagePath: '/busy', pageTitle: 'Busy', totalUsers: 8, sessions: 12, screenPageViews: 31, eventCount: 40, conversions: 2);

    app()->instance(GA4ReportsDataClientInterface::class, new class($busy) implements GA4ReportsDataClientInterface, TellsWhenPageMetricsWereCut
    {
        public function __construct(private readonly GA4ReportsPageMetricData $busy) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function dailyMetrics(GA4ReportsWindowData $window): array
        {
            return [];
        }

        public function pageMetrics(GA4ReportsWindowData $window): array
        {
            return [$this->busy];
        }

        public function pageMetricsWereCut(): bool
        {
            return true;
        }
    });

    SyncGA4ReportsMetricsAction::run();
    Date::setTestNow();

    expect(GA4ReportsPageMetric::query()->orderBy('page_path')->pluck('page_path')->all())->toBe(['/busy', '/quiet']);
});

it('persists GA4 metrics through natural keys', function (): void {
    $firstDailyMetric = PersistGA4ReportsDailyMetricAction::run(new GA4ReportsDailyMetricData(
        propertyId: '123456789',
        metricDate: CarbonImmutable::parse('2026-05-04'),
        totalUsers: 10,
        sessions: 20,
        screenPageViews: 30,
        engagedSessions: 15,
        engagementRate: 0.75,
        averageSessionDuration: 42.5,
        eventCount: 80,
        conversions: 4,
    ));
    $updatedDailyMetric = PersistGA4ReportsDailyMetricAction::run(new GA4ReportsDailyMetricData(
        propertyId: '123456789',
        metricDate: CarbonImmutable::parse('2026-05-04'),
        totalUsers: 11,
        sessions: 21,
        screenPageViews: 31,
        engagedSessions: 16,
        engagementRate: 0.8,
        averageSessionDuration: 43.5,
        eventCount: 81,
        conversions: 5,
    ));

    $firstPageMetric = PersistGA4ReportsPageMetricAction::run(new GA4ReportsPageMetricData(
        propertyId: '123456789',
        metricDate: CarbonImmutable::parse('2026-05-04'),
        pagePath: '/about',
        pageTitle: 'About',
        totalUsers: 8,
        sessions: 12,
        screenPageViews: 22,
        eventCount: 40,
        conversions: 2,
    ));
    $updatedPageMetric = PersistGA4ReportsPageMetricAction::run(new GA4ReportsPageMetricData(
        propertyId: '123456789',
        metricDate: CarbonImmutable::parse('2026-05-04'),
        pagePath: '/about',
        pageTitle: 'About Us',
        totalUsers: 9,
        sessions: 13,
        screenPageViews: 23,
        eventCount: 41,
        conversions: 3,
    ));

    expect($updatedDailyMetric->getKey())->toBe($firstDailyMetric->getKey())
        ->and($updatedDailyMetric->screen_page_views)->toBe(31)
        ->and($updatedPageMetric->getKey())->toBe($firstPageMetric->getKey())
        ->and($updatedPageMetric->page_title)->toBe('About Us')
        ->and(GA4ReportsDailyMetric::query()->count())->toBe(1)
        ->and(GA4ReportsPageMetric::query()->count())->toBe(1);
});

it('skips GA4 sync when the property window is already locked', function (): void {
    Date::setTestNow(Date::create(2026, 5, 5, 12, 0, 0));
    configureGA4ReportsSettings();

    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(configured: true));

    $lock = Cache::lock('capell-ga4-reports:sync:123456789:2026-05-03:2026-05-04', 3600);
    $lock->get();

    try {
        $result = SyncGA4ReportsMetricsAction::run();
    } finally {
        $lock->release();
        Date::setTestNow();
    }

    expect($result->synced)->toBeFalse()
        ->and($result->message)->toBe(__('capell-ga4-reports::sync.already_running'))
        ->and(GA4ReportsSyncRun::query()->count())->toBe(0);
});

it('builds overview trend and top page data from local tables only', function (): void {
    configureGA4ReportsSettings();

    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-05-03',
        'total_users' => 5,
        'sessions' => 10,
        'screen_page_views' => 20,
        'engaged_sessions' => 6,
        'engagement_rate' => 0.6,
        'average_session_duration' => 20,
        'event_count' => 40,
        'conversions' => 1,
    ]);
    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-05-04',
        'total_users' => 8,
        'sessions' => 20,
        'screen_page_views' => 35,
        'engaged_sessions' => 14,
        'engagement_rate' => 0.7,
        'average_session_duration' => 50,
        'event_count' => 60,
        'conversions' => 3,
    ]);
    GA4ReportsPageMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-05-04',
        'page_path' => '/about',
        'page_title' => 'About',
        'total_users' => 8,
        'sessions' => 20,
        'screen_page_views' => 35,
        'event_count' => 60,
        'conversions' => 3,
    ]);

    $window = new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-03'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    );

    $overview = BuildGA4ReportsOverviewAction::run($window);
    $trend = BuildGA4ReportsTrendAction::run($window);
    $topPages = BuildTopGA4ReportsPagesAction::run($window);

    expect($overview->screenPageViews)->toBe(55)
        ->and($overview->sessions)->toBe(30)
        ->and($overview->totalUsers)->toBe(13)
        ->and($overview->eventCount)->toBe(100)
        ->and($overview->conversions)->toBe(4)
        ->and($overview->engagementRate)->toBe(0.6667)
        ->and($overview->averageSessionDuration)->toBe(40.0)
        ->and($trend)->toHaveCount(2)
        ->and($trend[0]->screenPageViews)->toBe(20)
        ->and($topPages)->toHaveCount(1)
        ->and($topPages[0]->pagePath)->toBe('/about')
        ->and($topPages[0]->screenPageViews)->toBe(35);
});

it('shows GA4 trend dates in the active locale even after the trend was cached in another language', function (): void {
    $day = CarbonImmutable::parse('2026-03-01');
    $window = new GA4ReportsWindowData(startsAt: $day, endsAt: $day, propertyId: '123456789');

    GA4ReportsDailyMetric::query()->create([
        'property_id' => $window->propertyId,
        'metric_date' => $day,
        'sessions' => 10,
    ]);

    $originalLocale = app()->getLocale();

    try {
        app()->setLocale('en');
        $english = BuildGA4ReportsTrendAction::run($window);

        app()->setLocale('de');
        $german = BuildGA4ReportsTrendAction::run($window);

        app()->setLocale('en');
        $englishAgain = BuildGA4ReportsTrendAction::run($window);

        expect($english[0]->label)->toBe('1 Mar')
            ->and($german[0]->label)->toBe('1 Mär')
            ->and($german[0]->sessions)->toBe(10)
            ->and($englishAgain[0]->label)->toBe('1 Mar');
    } finally {
        app()->setLocale($originalLocale);
    }
});

it('builds GA4 digest data and exports it as CSV', function (): void {
    configureGA4ReportsSettings();

    GA4ReportsDailyMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-05-03',
        'total_users' => 5,
        'sessions' => 10,
        'screen_page_views' => 20,
        'engaged_sessions' => 6,
        'engagement_rate' => 0.6,
        'average_session_duration' => 20,
        'event_count' => 40,
        'conversions' => 1,
    ]);
    GA4ReportsPageMetric::query()->create([
        'property_id' => '123456789',
        'metric_date' => '2026-05-03',
        'page_path' => '/pricing',
        'page_title' => 'Pricing',
        'total_users' => 5,
        'sessions' => 10,
        'screen_page_views' => 20,
        'event_count' => 40,
        'conversions' => 1,
    ]);

    $window = new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-03'),
        endsAt: CarbonImmutable::parse('2026-05-03'),
        propertyId: '123456789',
    );

    $digest = BuildGA4ReportsDigestAction::run($window, 5);
    $csvRows = ga4ReportsCsvRows(ExportGA4ReportsDigestCsvAction::run($window, 5));

    expect($digest?->overview->screenPageViews)->toBe(20)
        ->and($digest?->topPages)->toHaveCount(1)
        ->and($csvRows[0])->toBe(['section', 'label', 'value', 'sessions', 'total_users', 'conversions', 'extra'])
        ->and($csvRows)->toContain(['overview', 'screen_page_views', '20', '', '', '', ''])
        ->and($csvRows)->toContain(['overview', 'event_count', '40', '', '', '', ''])
        ->and($csvRows)->toContain(['top_page', '/pricing', '20', '10', '5', '1', 'Pricing']);
});

it('returns an empty sync result when GA4 is not configured', function (): void {
    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(configured: false));

    $result = SyncGA4ReportsMetricsAction::run();

    expect($result->synced)->toBeFalse()
        ->and(GA4ReportsSyncRun::query()->count())->toBe(0);
});

it('records a failed sync run when GA4 fetches fail', function (): void {
    configureGA4ReportsSettings();

    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(
        configured: true,
        shouldFail: true,
    ));

    $result = SyncGA4ReportsMetricsAction::run();
    $syncRun = GA4ReportsSyncRun::query()->first();

    expect($result->synced)->toBeFalse()
        ->and($syncRun)->toBeInstanceOf(GA4ReportsSyncRun::class)
        ->and($syncRun?->status)->toBe('failed')
        ->and($syncRun?->error_message)->toBe('GA4 client failed.')
        ->and($syncRun?->finished_at)->not->toBeNull();
});

it('redacts credential values from persisted GA4 sync failures', function (): void {
    configureGA4ReportsSettings();

    $credentialsPath = tempnam(sys_get_temp_dir(), 'ga4-reports-credentials-');
    expect($credentialsPath)->toBeString();

    file_put_contents($credentialsPath, json_encode([
        'client_email' => 'analytics-service@example.test',
        'private_key_id' => 'private-key-id-secret',
        'private_key' => 'fixture-private-key-secret',
        'client_id' => 'client-id-secret',
        'token_uri' => 'https://oauth2.example.test/token',
    ], JSON_THROW_ON_ERROR));

    /** @var GA4ReportsSettings $settings */
    $settings = app(GA4ReportsSettings::class);
    $settings->credentials_path = $credentialsPath;

    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(
        configured: true,
        shouldFail: true,
        failureMessage: 'Authorization: Bearer access-token-secret private_key=private-key-secret token_uri=https://oauth2.example.test/token path=' . $credentialsPath,
    ));

    try {
        $result = SyncGA4ReportsMetricsAction::run();
        $syncRun = GA4ReportsSyncRun::query()->first();
    } finally {
        unlink($credentialsPath);
    }

    expect($result->synced)->toBeFalse()
        ->and($syncRun?->error_message)->toContain('Authorization: Bearer [redacted]')
        ->and($syncRun?->error_message)->toContain('private_key=[redacted]')
        ->and($syncRun?->error_message)->toContain('token_uri=[redacted]')
        ->and($syncRun?->error_message)->not->toContain('access-token-secret')
        ->and($syncRun?->error_message)->not->toContain('private-key-secret')
        ->and($syncRun?->error_message)->not->toContain('oauth2.example.test')
        ->and($syncRun?->error_message)->not->toContain($credentialsPath);
});
it('queues GA4 synchronization as unique background work', function (): void {
    Queue::fake();

    SyncGA4ReportsMetricsAction::dispatch();

    Queue::assertCount(1);
    expect((new SyncGA4ReportsMetricsAction)->getJobUniqueId())->toBe('ga4-reports-metrics-sync');
});
