<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Support\Insights;

use Capell\GA4Reports\Contracts\GA4ReportsDataClientInterface;
use Capell\GA4Reports\Data\GA4ReportsConfigData;
use Capell\GA4Reports\Data\GA4ReportsDailyMetricData;
use Capell\GA4Reports\Data\GA4ReportsPageMetricData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Enums\GA4ReportsProblem;
use Capell\GA4Reports\Exceptions\GA4ReportsApiException;
use Capell\GA4Reports\Exceptions\GA4ReportsMissingAccessTokenException;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

final class GA4ReportsDataClient implements GA4ReportsDataClientInterface, TellsWhenPageMetricsWereCut
{
    private const string SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    private const int PAGE_METRIC_PAGE_SIZE = 250;

    private const int MAX_PAGE_METRIC_ROWS = 5000;

    /** The lengths the page metrics table keeps; one longer value would fail the whole sync. */
    private const int MAX_PAGE_PATH_LENGTH = 512;

    private const int MAX_PAGE_TITLE_LENGTH = 255;

    /**
     * @var list<int>
     */
    private const array RETRYABLE_HTTP_STATUSES = [
        408,
        425,
        429,
        500,
        502,
        503,
        504,
    ];

    private bool $pageMetricsWereCut = false;

    private ?string $accessToken = null;

    private int $accessTokenExpiresAt = 0;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        #[SensitiveParameter]
        private readonly array $config,
    ) {}

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return array_diff_key($this->config, ['service_account_key' => null]);
    }

    /**
     * The client for what the owner has saved.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function fromSettings(GA4ReportsConfigData $config, array $overrides = []): self
    {
        return new self([
            'enabled' => $config->enabled,
            'property_id' => $config->propertyId,
            'credentials_path' => $config->credentialsPath,
            'service_account_key' => $config->hasStoredKey ? resolve(GA4ReportsSettings::class)->service_account_key : null,
            'http_timeout' => config('capell-ga4-reports.http_timeout', 20),
            'http_retry_times' => config('capell-ga4-reports.http_retry_times', 3),
            'http_retry_delay_ms' => config('capell-ga4-reports.http_retry_delay_ms', 250),
            'http_retry_max_delay_ms' => config('capell-ga4-reports.http_retry_max_delay_ms', 5000),
            ...$overrides,
        ]);
    }

    public function isConfigured(): bool
    {
        return ($this->config['enabled'] ?? false) === true
            && $this->configuredPropertyId() !== ''
            && ($this->configuredKey() !== '' || $this->configuredCredentialsPath() !== '');
    }

    public function dailyMetrics(GA4ReportsWindowData $window): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $rows = $this->runReport($window, ['date'], [
            'totalUsers',
            'sessions',
            'screenPageViews',
            'engagedSessions',
            'engagementRate',
            'averageSessionDuration',
            'eventCount',
            'keyEvents',
        ]);

        $metrics = [];

        foreach ($rows as $row) {
            $dimensionValues = $this->dimensionValues($row);
            $metricValues = $this->metricValues($row);
            $date = $dimensionValues[0] ?? null;
            if (! is_string($date)) {
                continue;
            }

            if ($date === '') {
                continue;
            }

            $metricDate = CarbonImmutable::createFromFormat('Ymd', $date);

            $metrics[] = new GA4ReportsDailyMetricData(
                propertyId: $window->propertyId,
                metricDate: $metricDate instanceof CarbonImmutable ? $metricDate : $window->startsAt,
                totalUsers: $this->integerMetric($metricValues, 0),
                sessions: $this->integerMetric($metricValues, 1),
                screenPageViews: $this->integerMetric($metricValues, 2),
                engagedSessions: $this->integerMetric($metricValues, 3),
                engagementRate: $this->floatMetric($metricValues, 4),
                averageSessionDuration: $this->floatMetric($metricValues, 5),
                eventCount: $this->integerMetric($metricValues, 6),
                conversions: $this->integerMetric($metricValues, 7),
            );
        }

        return $this->withQuietDays($metrics);
    }

    public function pageMetricsWereCut(): bool
    {
        return $this->pageMetricsWereCut;
    }

    public function pageMetrics(GA4ReportsWindowData $window): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $rows = $this->paginatedPageReportRows($window);

        $metrics = [];

        foreach ($rows as $row) {
            $dimensionValues = $this->dimensionValues($row);
            $metricValues = $this->metricValues($row);
            $date = $dimensionValues[0] ?? null;
            $pagePath = $dimensionValues[1] ?? null;
            if (! is_string($date)) {
                continue;
            }

            if ($date === '') {
                continue;
            }

            if (! is_string($pagePath)) {
                continue;
            }

            if (trim($pagePath) === '') {
                continue;
            }

            $pageTitle = $dimensionValues[2] ?? null;

            $metricDate = CarbonImmutable::createFromFormat('Ymd', $date);

            $metric = new GA4ReportsPageMetricData(
                propertyId: $window->propertyId,
                metricDate: $metricDate instanceof CarbonImmutable ? $metricDate : $window->startsAt,
                pagePath: mb_substr($pagePath, 0, self::MAX_PAGE_PATH_LENGTH),
                pageTitle: is_string($pageTitle) && trim($pageTitle) !== '' ? mb_substr($pageTitle, 0, self::MAX_PAGE_TITLE_LENGTH) : null,
                totalUsers: $this->integerMetric($metricValues, 0),
                sessions: $this->integerMetric($metricValues, 1),
                screenPageViews: $this->integerMetric($metricValues, 2),
                eventCount: $this->integerMetric($metricValues, 3),
                conversions: $this->integerMetric($metricValues, 4),
            );
            // MySQL and MariaDB take /About and /about for the same row, and the second would replace the first.
            $key = $date . ' ' . mb_strtolower($metric->pagePath);
            $known = $metrics[$key] ?? null;

            $metrics[$key] = $known instanceof GA4ReportsPageMetricData ? $this->mergePageMetrics($known, $metric) : $metric;
        }

        return array_values($metrics);
    }

    /**
     * Google sends one row for each title a page had that day, and one for each way its address was written. They are
     * one page here, under the title and the address with the most views, which come first.
     */
    private function mergePageMetrics(GA4ReportsPageMetricData $first, GA4ReportsPageMetricData $second): GA4ReportsPageMetricData
    {
        return new GA4ReportsPageMetricData(
            propertyId: $first->propertyId,
            metricDate: $first->metricDate,
            pagePath: $first->pagePath,
            pageTitle: $first->pageTitle ?? $second->pageTitle,
            totalUsers: $first->totalUsers + $second->totalUsers,
            sessions: $first->sessions + $second->sessions,
            screenPageViews: $first->screenPageViews + $second->screenPageViews,
            eventCount: $first->eventCount + $second->eventCount,
            conversions: $first->conversions + $second->conversions,
        );
    }

    /**
     * Google leaves out a day without visits. Between two days it did send, such a day is a counted nothing, not a
     * missing figure; before the first and after the last it may still be on its way.
     *
     * @param  list<GA4ReportsDailyMetricData>  $metrics
     * @return list<GA4ReportsDailyMetricData>
     */
    private function withQuietDays(array $metrics): array
    {
        $byDay = [];

        foreach ($metrics as $metric) {
            $byDay[$metric->metricDate->toDateString()] = $metric;
        }

        if (count($byDay) < 2) {
            return $metrics;
        }

        ksort($byDay);
        $first = $byDay[array_key_first($byDay)];
        $lastDay = array_key_last($byDay);
        $complete = [];

        for ($day = $first->metricDate; $day->toDateString() <= $lastDay; $day = $day->addDay()) {
            $complete[] = $byDay[$day->toDateString()] ?? new GA4ReportsDailyMetricData(
                propertyId: $first->propertyId,
                metricDate: $day,
                totalUsers: 0,
                sessions: 0,
                screenPageViews: 0,
                engagedSessions: 0,
                engagementRate: 0.0,
                averageSessionDuration: 0.0,
                eventCount: 0,
                conversions: 0,
            );
        }

        return $complete;
    }

    /**
     * @param  list<string>  $dimensions
     * @param  list<string>  $metrics
     * @param  list<array<string, mixed>>  $orderBys
     * @return list<array<string, mixed>>
     */
    private function runReport(
        GA4ReportsWindowData $window,
        array $dimensions,
        array $metrics,
        int $limit = 1000,
        int $offset = 0,
        array $orderBys = [],
    ): array {
        $payload = [
            'dateRanges' => [[
                'startDate' => $window->startsAt->toDateString(),
                'endDate' => $window->endsAt->toDateString(),
            ]],
            'dimensions' => array_map(
                fn (string $dimension): array => ['name' => $dimension],
                $dimensions,
            ),
            'metrics' => array_map(
                fn (string $metric): array => ['name' => $metric],
                $metrics,
            ),
            'limit' => $limit,
            'offset' => $offset,
        ];

        if ($orderBys !== []) {
            $payload['orderBys'] = $orderBys;
        }

        $accessToken = $this->accessToken();

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout($this->httpTimeout())
            ->retry(
                $this->httpRetryTimes(),
                fn (int $attempt, Throwable $exception): int => $this->httpRetryDelayMilliseconds($attempt, $exception),
                fn (Throwable $exception, PendingRequest $request, ?string $method): bool => $this->shouldRetryHttpException($exception),
                throw: false,
            )
            ->post('https://analyticsdata.googleapis.com/v1beta/properties/' . $window->propertyId . ':runReport', $payload);

        if (! $response->successful()) {
            throw new GA4ReportsApiException($this->dataApiFailureMessage($response), $this->dataApiProblem($response));
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $response->json('rows', []);

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paginatedPageReportRows(GA4ReportsWindowData $window): array
    {
        $rows = [];
        $offset = 0;
        $this->pageMetricsWereCut = true;
        $orderBys = [[
            'metric' => ['metricName' => 'screenPageViews'],
            'desc' => true,
        ]];

        while ($offset < self::MAX_PAGE_METRIC_ROWS) {
            $pageRows = $this->runReport($window, ['date', 'pagePath', 'pageTitle'], [
                'totalUsers',
                'sessions',
                'screenPageViews',
                'eventCount',
                'keyEvents',
            ], self::PAGE_METRIC_PAGE_SIZE, $offset, $orderBys);

            $rows = array_merge($rows, $pageRows);

            if (count($pageRows) < self::PAGE_METRIC_PAGE_SIZE) {
                $this->pageMetricsWereCut = false;

                break;
            }

            $offset += self::PAGE_METRIC_PAGE_SIZE;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function dimensionValues(array $row): array
    {
        return $this->values($row, 'dimensionValues');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function metricValues(array $row): array
    {
        return $this->values($row, 'metricValues');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function values(array $row, string $key): array
    {
        $values = $row[$key] ?? [];

        if (! is_array($values)) {
            return [];
        }

        $mappedValues = [];

        foreach ($values as $value) {
            if (! is_array($value)) {
                continue;
            }

            $mappedValue = $value['value'] ?? null;

            $mappedValues[] = is_string($mappedValue) ? $mappedValue : '';
        }

        return $mappedValues;
    }

    /**
     * @param  list<string>  $values
     */
    private function integerMetric(array $values, int $index): int
    {
        $value = $values[$index] ?? '0';

        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    /**
     * @param  list<string>  $values
     */
    private function floatMetric(array $values, int $index): float
    {
        $value = $values[$index] ?? '0';

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function key(): ServiceAccountKey
    {
        $storedKey = $this->configuredKey();

        return $storedKey !== '' ? ServiceAccountKey::parse($storedKey) : ServiceAccountKey::fromFile($this->configuredCredentialsPath());
    }

    private function accessToken(): string
    {
        $now = Date::now()->getTimestamp();
        if ($this->accessToken !== null && $this->accessTokenExpiresAt > $now + 60) {
            return $this->accessToken;
        }

        $key = $this->key();
        $cacheKey = $this->accessTokenCacheKey($key);
        $cachedAccessToken = $this->usesTokenCache() ? $this->cachedAccessToken($cacheKey, $now) : null;

        if ($cachedAccessToken !== null) {
            return $cachedAccessToken;
        }

        $issuedAt = $now;
        $assertion = $this->jwt([
            'iss' => $key->clientEmail,
            'scope' => self::SCOPE,
            'aud' => ServiceAccountKey::TOKEN_URI,
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
        ], $key->privateKey);

        $response = Http::asForm()
            ->withoutRedirecting()
            ->timeout($this->httpTimeout())
            ->retry(
                $this->httpRetryTimes(),
                fn (int $attempt, Throwable $exception): int => $this->httpRetryDelayMilliseconds($attempt, $exception),
                fn (Throwable $exception, PendingRequest $request, ?string $method): bool => $this->shouldRetryHttpException($exception),
                throw: false,
            )
            ->post(ServiceAccountKey::TOKEN_URI, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);

        if (! $response->successful()) {
            throw new GA4ReportsApiException($this->tokenFailureMessage($response), $this->tokenProblem($response));
        }

        $accessToken = $response->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            throw GA4ReportsMissingAccessTokenException::fromTokenResponse();
        }

        $expiresIn = $response->json('expires_in');
        $expiresAt = $now + (is_numeric($expiresIn) ? max(60, (int) $expiresIn) : 3600);
        $this->accessToken = $accessToken;
        $this->accessTokenExpiresAt = $expiresAt;
        $this->cacheAccessToken($cacheKey, $accessToken, $expiresAt, $now);

        return $accessToken;
    }

    private function cachedAccessToken(string $cacheKey, int $now): ?string
    {
        $encrypted = Cache::store($this->tokenCacheStore())->get($cacheKey);

        if (! is_string($encrypted)) {
            return null;
        }

        try {
            $payload = json_decode(Crypt::decryptString($encrypted), true, 2, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($payload)) {
            return null;
        }

        $accessToken = $payload['access_token'] ?? null;
        $expiresAt = $payload['expires_at'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            return null;
        }

        if (! is_int($expiresAt) || $expiresAt <= $now + 60) {
            return null;
        }

        $this->accessToken = $accessToken;
        $this->accessTokenExpiresAt = $expiresAt;

        return $accessToken;
    }

    private function cacheAccessToken(string $cacheKey, string $accessToken, int $expiresAt, int $now): void
    {
        Cache::store($this->tokenCacheStore())->put(
            $cacheKey,
            Crypt::encryptString(json_encode([
                'access_token' => $accessToken,
                'expires_at' => $expiresAt,
            ], JSON_THROW_ON_ERROR)),
            max(60, $expiresAt - $now - 60),
        );
    }

    /** A new key of the same account asks Google again, so a key that was taken back is not covered by the old answer. */
    private function accessTokenCacheKey(ServiceAccountKey $key): string
    {
        return 'capell-ga4-reports:access-token:' . hash('sha256', implode('|', [
            $key->clientEmail,
            hash('sha256', $key->privateKey),
            ServiceAccountKey::TOKEN_URI,
            self::SCOPE,
        ]));
    }

    /** A check of the connection asks Google itself, and not what it answered up to an hour ago. */
    private function usesTokenCache(): bool
    {
        return ($this->config['uses_token_cache'] ?? true) === true;
    }

    private function tokenCacheStore(): ?string
    {
        $store = $this->config['token_cache_store'] ?? config('capell-ga4-reports.token_cache_store');

        return is_string($store) && $store !== '' ? $store : null;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function jwt(array $claims, #[SensitiveParameter] string $privateKey): string
    {
        $segments = [
            $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR)),
        ];
        $privateKeyResource = openssl_pkey_get_private($privateKey);

        throw_unless(
            $privateKeyResource !== false,
            GA4ReportsApiException::class,
            'GA4 Reports credentials private key could not sign authentication token.',
            GA4ReportsProblem::KeyUnusable,
        );

        $signature = '';
        $signed = openssl_sign(implode('.', $segments), $signature, $privateKeyResource, OPENSSL_ALGO_SHA256);

        throw_unless(
            $signed && $signature !== '',
            GA4ReportsApiException::class,
            'GA4 Reports credentials private key could not sign authentication token.',
            GA4ReportsProblem::KeyUnusable,
        );

        $segments[] = $this->base64UrlEncode($signature);

        return implode('.', $segments);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function configuredPropertyId(): string
    {
        $propertyId = $this->config['property_id'] ?? null;

        return is_string($propertyId) ? trim($propertyId) : '';
    }

    private function configuredKey(): string
    {
        $key = $this->config['service_account_key'] ?? null;

        return is_string($key) ? $key : '';
    }

    private function configuredCredentialsPath(): string
    {
        $credentialsPath = $this->config['credentials_path'] ?? null;

        return is_string($credentialsPath) ? trim($credentialsPath) : '';
    }

    private function httpTimeout(): int
    {
        return max(1, (int) ($this->config['http_timeout'] ?? 20));
    }

    private function httpRetryTimes(): int
    {
        return max(1, (int) ($this->config['http_retry_times'] ?? 3));
    }

    private function httpRetryDelayMilliseconds(int $attempt, Throwable $exception): int
    {
        $retryAfterMilliseconds = $this->retryAfterMilliseconds($exception);

        if ($retryAfterMilliseconds !== null) {
            return min($retryAfterMilliseconds, $this->httpRetryMaxDelayMilliseconds());
        }

        $baseDelay = max(0, (int) ($this->config['http_retry_delay_ms'] ?? 250));

        if ($baseDelay === 0) {
            return 0;
        }

        $backoffMultiplier = 2 ** max(0, $attempt - 1);

        return min($baseDelay * $backoffMultiplier, $this->httpRetryMaxDelayMilliseconds());
    }

    private function httpRetryMaxDelayMilliseconds(): int
    {
        return max(0, (int) ($this->config['http_retry_max_delay_ms'] ?? 5000));
    }

    private function shouldRetryHttpException(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if (! $exception instanceof RequestException) {
            return false;
        }

        if ($this->isQuotaResponse($exception->response)) {
            return true;
        }

        return in_array($exception->response->status(), self::RETRYABLE_HTTP_STATUSES, true);
    }

    private function retryAfterMilliseconds(Throwable $exception): ?int
    {
        if (! $exception instanceof RequestException) {
            return null;
        }

        $retryAfter = $exception->response->header('Retry-After');

        if (! is_string($retryAfter) || trim($retryAfter) === '') {
            return null;
        }

        $retryAfter = trim($retryAfter);

        if (ctype_digit($retryAfter)) {
            return max(0, (int) $retryAfter * 1000);
        }

        $retryAfterTimestamp = Date::parse($retryAfter)->getTimestamp();

        if ($retryAfterTimestamp === false) {
            return null;
        }

        return max(0, ($retryAfterTimestamp - Date::now()->getTimestamp()) * 1000);
    }

    private function dataApiFailureMessage(Response $response): string
    {
        if ($this->isQuotaResponse($response)) {
            return 'GA4 Reports Data API quota was exhausted with HTTP status ' . $response->status() . '.';
        }

        return 'GA4 Reports Data API request failed with HTTP status ' . $response->status() . '.';
    }

    private function tokenFailureMessage(Response $response): string
    {
        if ($this->isQuotaResponse($response)) {
            return 'GA4 Reports token request was rate limited with HTTP status ' . $response->status() . '.';
        }

        return 'GA4 Reports token request failed with HTTP status ' . $response->status() . '.';
    }

    private function dataApiProblem(Response $response): GA4ReportsProblem
    {
        return match (true) {
            $this->isQuotaResponse($response) => GA4ReportsProblem::Busy,
            $response->status() === 401 => GA4ReportsProblem::KeyRefused,
            // Google says the same of a property that is not there as of one the key may not read.
            $response->status() === 403 => in_array('SERVICE_DISABLED', (array) data_get($response->json(), 'error.details.*.reason'), true)
                ? GA4ReportsProblem::ApiSwitchedOff
                : GA4ReportsProblem::AccessMissing,
            $response->clientError() => GA4ReportsProblem::PropertyUnknown,
            default => GA4ReportsProblem::Unreachable,
        };
    }

    private function tokenProblem(Response $response): GA4ReportsProblem
    {
        return match (true) {
            $this->isQuotaResponse($response) => GA4ReportsProblem::Busy,
            $response->clientError() => GA4ReportsProblem::KeyRefused,
            default => GA4ReportsProblem::Unreachable,
        };
    }

    private function isQuotaResponse(Response $response): bool
    {
        if ($response->status() === 429) {
            return true;
        }

        $errorStatus = $response->json('error.status');

        return is_string($errorStatus) && mb_strtoupper($errorStatus) === 'RESOURCE_EXHAUSTED';
    }
}
