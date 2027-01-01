<?php

declare(strict_types=1);

use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Exceptions\GA4ReportsApiException;
use Capell\GA4Reports\Exceptions\GA4ReportsMissingAccessTokenException;
use Capell\GA4Reports\Support\Insights\GA4ReportsDataClient;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;

uses(GA4ReportsTestCase::class);

beforeEach(function (): void {
    Cache::flush();
});

function createGA4ReportsCredentialsFile(string $tokenUri = 'https://oauth2.googleapis.com/token'): string
{
    $credentialsPath = tempnam(sys_get_temp_dir(), 'ga4-credentials');
    $privateKey = openssl_pkey_new([
        'private_key_bits' => 1024,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);
    $privateKeyContents = '';

    expect($credentialsPath)->toBeString();

    throw_if($privateKey === false, RuntimeException::class, 'Expected OpenSSL to create a private key for GA4 credentials.');

    openssl_pkey_export($privateKey, $privateKeyContents);

    file_put_contents($credentialsPath, json_encode([
        'client_email' => 'ga4-reports@example.iam.gserviceaccount.com',
        'private_key' => $privateKeyContents,
        'token_uri' => $tokenUri,
    ], JSON_THROW_ON_ERROR));

    return $credentialsPath;
}

it('rejects credential supplied token endpoints before sending a request', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile('https://127.0.0.1/token?secret=credential-secret');

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => Http::response(['rows' => []], 200),
    ]);

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123',
        'credentials_path' => $credentialsPath,
    ]);

    expect(fn (): array => $client->dailyMetrics(new GA4ReportsWindowData(
        CarbonImmutable::now()->subDay(),
        CarbonImmutable::now(),
        '123',
    )))->toThrow(GA4ReportsApiException::class, 'unsupported service account token endpoint');

    unlink($credentialsPath);

    Http::assertNothingSent();
});

/**
 * @return array{dimensionValues: list<array{value: string}>, metricValues: list<array{value: string}>}
 */
function createGA4ReportsDailyReportRow(): array
{
    return [
        'dimensionValues' => [
            ['value' => '20260504'],
        ],
        'metricValues' => [
            ['value' => '12'],
            ['value' => '20'],
            ['value' => '45'],
            ['value' => '14'],
            ['value' => '0.7'],
            ['value' => '63.4'],
            ['value' => '90'],
            ['value' => '3'],
        ],
    ];
}

/**
 * @return array{dimensionValues: list<array{value: string}>, metricValues: list<array{value: string}>}
 */
function createGA4ReportsPageReportRow(int $index): array
{
    return [
        'dimensionValues' => [
            ['value' => '20260504'],
            ['value' => '/page-' . $index],
            ['value' => 'Page ' . $index],
        ],
        'metricValues' => [
            ['value' => (string) (100 + $index)],
            ['value' => (string) (90 + $index)],
            ['value' => (string) (80 + $index)],
            ['value' => (string) (70 + $index)],
            ['value' => (string) (60 + $index)],
        ],
    ];
}

it('is not configured without all required config values', function (): void {
    expect(new GA4ReportsDataClient(['enabled' => false, 'property_id' => '123', 'credentials_path' => '/tmp/service.json']))
        ->isConfigured()->toBeFalse()
        ->and(new GA4ReportsDataClient(['enabled' => true, 'property_id' => '', 'credentials_path' => '/tmp/service.json']))
        ->isConfigured()->toBeFalse()
        ->and(new GA4ReportsDataClient(['enabled' => true, 'property_id' => '123', 'credentials_path' => '']))
        ->isConfigured()->toBeFalse();
});

it('rejects credentials with an unsupported token endpoint before sending a request', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile('http://127.0.0.1/token');

    Http::fake();

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ]);

    expect(fn (): array => $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    )))->toThrow(GA4ReportsApiException::class, 'unsupported service account token endpoint');

    unlink($credentialsPath);

    Http::assertNothingSent();
});

it('counts a day without visits as nothing, so a small site can compare two periods', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();
    $dayRow = static function (string $day): array {
        $row = createGA4ReportsDailyReportRow();
        $row['dimensionValues'][0]['value'] = $day;

        return $row;
    };

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => Http::response(['rows' => [$dayRow('20260504'), $dayRow('20260501')]], 200),
    ]);

    $metrics = collect(new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ])->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-04-28'),
        endsAt: CarbonImmutable::parse('2026-05-05'),
        propertyId: '123456789',
    )));

    unlink($credentialsPath);

    // Days before the first and after the last answer stay missing: Google may still be counting them.
    expect($metrics->map(static fn ($metric): string => $metric->metricDate->toDateString() . ' ' . $metric->sessions)->all())
        ->toBe(['2026-05-01 20', '2026-05-02 0', '2026-05-03 0', '2026-05-04 20']);
});

it('disables redirect following on the GA4 token request', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();
    $options = [];

    Http::fake(function (Request $request, array $requestOptions) use (&$options): PromiseInterface {
        if ($request->url() === 'https://oauth2.googleapis.com/token') {
            $options = $requestOptions;

            return Http::response(['access_token' => 'test-token'], 200);
        }

        return Http::response(['rows' => []], 200);
    });

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ]);

    $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    ));

    unlink($credentialsPath);

    expect(data_get($options, 'allow_redirects'))->toBeFalse();
});

it('maps GA4 daily and page report rows into data objects', function (): void {
    Date::setTestNow(Date::create(2026, 5, 5, 12, 0, 0));
    $credentialsPath = createGA4ReportsCredentialsFile();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => Http::sequence()
            ->push([
                'rows' => [createGA4ReportsDailyReportRow()],
            ], 200)
            ->push([
                'rows' => [[
                    'dimensionValues' => [
                        ['value' => '20260504'],
                        ['value' => '/about'],
                        ['value' => 'About'],
                    ],
                    'metricValues' => [
                        ['value' => '8'],
                        ['value' => '10'],
                        ['value' => '30'],
                        ['value' => '45'],
                        ['value' => '2'],
                    ],
                ]],
            ], 200),
    ]);

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ]);
    $window = new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    );

    $dailyMetrics = $client->dailyMetrics($window);
    $pageMetrics = $client->pageMetrics($window);

    unlink($credentialsPath);
    Date::setTestNow();

    expect($dailyMetrics)->toHaveCount(1)
        ->and($dailyMetrics[0]->metricDate->toDateString())->toBe('2026-05-04')
        ->and($dailyMetrics[0]->totalUsers)->toBe(12)
        ->and($dailyMetrics[0]->sessions)->toBe(20)
        ->and($dailyMetrics[0]->screenPageViews)->toBe(45)
        ->and($dailyMetrics[0]->engagedSessions)->toBe(14)
        ->and($dailyMetrics[0]->engagementRate)->toBe(0.7)
        ->and($dailyMetrics[0]->averageSessionDuration)->toBe(63.4)
        ->and($dailyMetrics[0]->eventCount)->toBe(90)
        ->and($dailyMetrics[0]->conversions)->toBe(3)
        ->and($pageMetrics)->toHaveCount(1)
        ->and($pageMetrics[0]->pagePath)->toBe('/about')
        ->and($pageMetrics[0]->pageTitle)->toBe('About')
        ->and($pageMetrics[0]->screenPageViews)->toBe(30)
        ->and($pageMetrics[0]->conversions)->toBe(2);
});

it('counts every view of a page that had two titles on one day, or an address with tracking words', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();
    $requestedDimensions = [];
    $row = static fn (string $path, string $title, int $views): array => [
        'dimensionValues' => [['value' => '20260504'], ['value' => $path], ['value' => $title]],
        'metricValues' => [['value' => '1'], ['value' => '1'], ['value' => (string) $views], ['value' => '1'], ['value' => '0']],
    ];

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => function (Request $request) use (&$requestedDimensions, $row): PromiseInterface {
            $requestedDimensions = array_column((array) $request->data()['dimensions'], 'name');

            return Http::response(['rows' => [
                $row('/pricing', 'Pricing', 500),
                $row('/' . str_repeat('a', 900), str_repeat('t', 300), 40),
                $row('/pricing', 'Prices', 3),
                $row('/Pricing', 'Pricing', 2),
            ]], 200);
        },
    ]);

    $pages = collect(new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ])->pageMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    )));

    unlink($credentialsPath);

    $pricing = $pages->where('pagePath', '/pricing');
    $long = $pages->firstWhere('screenPageViews', 40);

    expect($pages)->toHaveCount(2)
        ->and($pricing)->toHaveCount(1)
        ->and($pricing->first()?->screenPageViews)->toBe(505)
        ->and($pricing->first()?->pageTitle)->toBe('Pricing')
        // One address or title too long for the table would fail the whole sync on MySQL and PostgreSQL.
        ->and(mb_strlen((string) $long?->pagePath))->toBeLessThanOrEqual(512)
        ->and(mb_strlen((string) $long?->pageTitle))->toBeLessThanOrEqual(255)
        // With the query string, each advertisement click would be a page of its own.
        ->and($requestedDimensions)->not->toContain('pagePathPlusQueryString');
});

it('retries transient token requests before syncing metrics', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::sequence()
            ->push([], 503)
            ->push(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => Http::response([
            'rows' => [createGA4ReportsDailyReportRow()],
        ], 200),
    ]);

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
        'http_retry_times' => 2,
        'http_retry_delay_ms' => 0,
    ]);

    $metrics = $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    ));

    unlink($credentialsPath);

    Http::assertSentCount(3);

    expect($metrics)->toHaveCount(1)
        ->and($metrics[0]->screenPageViews)->toBe(45);
});

it('reuses cached access tokens across client instances', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'cached-token',
            'expires_in' => 3600,
        ], 200),
        'https://analyticsdata.googleapis.com/*' => Http::sequence()
            ->push([
                'rows' => [createGA4ReportsDailyReportRow()],
            ], 200)
            ->push([
                'rows' => [createGA4ReportsDailyReportRow()],
            ], 200),
    ]);

    $config = [
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ];
    $window = new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    );

    (new GA4ReportsDataClient($config))->dailyMetrics($window);
    (new GA4ReportsDataClient($config))->dailyMetrics($window);

    unlink($credentialsPath);

    Http::assertSentCount(3);
});

it('retries quota limited GA4 report requests before returning rows', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => Http::sequence()
            ->push([
                'error' => ['status' => 'RESOURCE_EXHAUSTED'],
            ], 429, ['Retry-After' => '0'])
            ->push([
                'rows' => [createGA4ReportsDailyReportRow()],
            ], 200),
    ]);

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
        'http_retry_times' => 2,
        'http_retry_delay_ms' => 0,
    ]);

    $metrics = $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    ));

    unlink($credentialsPath);

    Http::assertSentCount(3);

    expect($metrics)->toHaveCount(1)
        ->and($metrics[0]->totalUsers)->toBe(12);
});

it('reports quota exhaustion clearly after retry attempts are exhausted', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => Http::sequence()
            ->push([
                'error' => ['status' => 'RESOURCE_EXHAUSTED'],
            ], 429, ['Retry-After' => '0'])
            ->push([
                'error' => ['status' => 'RESOURCE_EXHAUSTED'],
            ], 429, ['Retry-After' => '0']),
    ]);

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
        'http_retry_times' => 2,
        'http_retry_delay_ms' => 0,
    ]);

    expect(fn (): array => $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    )))->toThrow(GA4ReportsApiException::class, 'GA4 Reports Data API quota was exhausted with HTTP status 429.');

    unlink($credentialsPath);

    Http::assertSentCount(3);
});

it('stores the cached access token encrypted', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();
    config(['cache.default' => 'array']);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'plain-secret-token', 'expires_in' => 3600], 200),
        'https://analyticsdata.googleapis.com/*' => Http::response(['rows' => [createGA4ReportsDailyReportRow()]], 200),
    ]);

    (new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ]))->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    ));

    $privateKey = data_get(json_decode((string) file_get_contents($credentialsPath), true), 'private_key');
    throw_unless(is_string($privateKey), RuntimeException::class, 'Expected a private key in the test file.');
    unlink($credentialsPath);

    $cacheKey = 'capell-ga4-reports:access-token:' . hash('sha256', 'ga4-reports@example.iam.gserviceaccount.com|' . hash('sha256', $privateKey) . '|https://oauth2.googleapis.com/token|https://www.googleapis.com/auth/analytics.readonly');
    $stored = Cache::get($cacheKey);

    throw_unless(is_string($stored), RuntimeException::class, 'Expected an encrypted token string in the cache.');

    expect(serialize($stored))->not->toContain('plain-secret-token')
        ->and(Crypt::decryptString($stored))->toContain('plain-secret-token');
});

it('throws a named exception when Google returns an empty access token', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => ''], 200),
        'https://analyticsdata.googleapis.com/*' => Http::response([], 200),
    ]);

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ]);

    expect(fn (): array => $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    )))->toThrow(GA4ReportsMissingAccessTokenException::class);

    unlink($credentialsPath);
    Http::assertSentCount(1);
});

it('throws when the GA4 API fails', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token'], 200),
        'https://analyticsdata.googleapis.com/*' => Http::response([], 500),
    ]);

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ]);

    expect(fn (): array => $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    )))->toThrow(GA4ReportsApiException::class, 'GA4 Reports Data API request failed with HTTP status 500.');

    unlink($credentialsPath);
});

it('fails clearly when credentials cannot sign the auth token', function (): void {
    $credentialsPath = tempnam(sys_get_temp_dir(), 'ga4-invalid-credentials');

    expect($credentialsPath)->toBeString();

    file_put_contents($credentialsPath, json_encode([
        'client_email' => 'ga4-reports@example.iam.gserviceaccount.com',
        'private_key' => 'not-a-private-key',
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ], JSON_THROW_ON_ERROR));

    Http::fake();

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
    ]);

    expect(fn (): array => $client->dailyMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    )))->toThrow(GA4ReportsApiException::class, 'private key could not sign authentication token');

    unlink($credentialsPath);
});

it('orders and paginates GA4 page report rows', function (): void {
    $credentialsPath = createGA4ReportsCredentialsFile();
    $insightsPayloads = [];
    $timeouts = [];
    $firstPageRows = array_map(
        createGA4ReportsPageReportRow(...),
        range(1, 250),
    );

    Http::fake(function (Request $request, array $options) use (&$insightsPayloads, &$timeouts, $firstPageRows): PromiseInterface {
        $timeouts[] = $options['timeout'] ?? null;

        if ($request->url() === 'https://oauth2.googleapis.com/token') {
            return Http::response(['access_token' => 'test-token'], 200);
        }

        $insightsPayloads[] = $request->data();

        return count($insightsPayloads) === 1
            ? Http::response(['rows' => $firstPageRows], 200)
            : Http::response(['rows' => [createGA4ReportsPageReportRow(251)]], 200);
    });

    $client = new GA4ReportsDataClient([
        'enabled' => true,
        'property_id' => '123456789',
        'credentials_path' => $credentialsPath,
        'http_timeout' => 14,
    ]);

    $metrics = $client->pageMetrics(new GA4ReportsWindowData(
        startsAt: CarbonImmutable::parse('2026-05-04'),
        endsAt: CarbonImmutable::parse('2026-05-04'),
        propertyId: '123456789',
    ));

    unlink($credentialsPath);

    expect($metrics)->toHaveCount(251)
        ->and($client->pageMetricsWereCut())->toBeFalse()
        ->and($insightsPayloads)->toHaveCount(2)
        ->and($insightsPayloads[0]['limit'])->toBe(250)
        ->and($insightsPayloads[0]['offset'])->toBe(0)
        ->and($insightsPayloads[0]['orderBys'][0]['metric']['metricName'])->toBe('screenPageViews')
        ->and($insightsPayloads[0]['orderBys'][0]['desc'])->toBeTrue()
        ->and($insightsPayloads[1]['offset'])->toBe(250)
        ->and($timeouts)->toBe([14, 14, 14]);
});

it('says when Google has more page rows than it fetches', function (): void {
    // Bug caught: the sync took a cut answer for the whole period and deleted the quiet pages.
    $credentialsPath = createGA4ReportsCredentialsFile();
    $page = array_map(createGA4ReportsPageReportRow(...), range(1, 250));

    Http::fake(static fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'
        ? Http::response(['access_token' => 'test-token'])
        : Http::response(['rows' => $page]));

    $client = new GA4ReportsDataClient(['enabled' => true, 'property_id' => '123456789', 'credentials_path' => $credentialsPath]);
    $day = CarbonImmutable::parse('2026-05-04');
    $client->pageMetrics(new GA4ReportsWindowData(startsAt: $day, endsAt: $day, propertyId: '123456789'));
    unlink($credentialsPath);

    expect($client->pageMetricsWereCut())->toBeTrue();
});
