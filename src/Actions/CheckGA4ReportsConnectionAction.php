<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Data\GA4ReportsConnectionData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Enums\GA4ReportsProblem;
use Capell\GA4Reports\Support\Insights\GA4ReportsDataClient;
use Illuminate\Support\Facades\Date;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Asks Google for yesterday's figures with what is saved. It keeps none of them, and passes nothing on of what Google
 * answers with an error, because that can repeat what was sent.
 *
 * @method static GA4ReportsConnectionData run()
 */
final class CheckGA4ReportsConnectionAction
{
    use AsFake;
    use AsObject;

    public function handle(): GA4ReportsConnectionData
    {
        $config = ResolveGA4ReportsConfigAction::run();

        // An owner checks before switching the reports on. Somebody is waiting, so it tries once and not for a minute.
        $client = GA4ReportsDataClient::fromSettings($config, [
            'enabled' => true,
            'http_timeout' => 10,
            'http_retry_times' => 1,
            'uses_token_cache' => false,
        ]);

        if (! $client->isConfigured()) {
            return new GA4ReportsConnectionData(isConnected: false);
        }

        $yesterday = Date::now()->toImmutable()->subDay()->startOfDay();

        try {
            $days = $client->dailyMetrics(new GA4ReportsWindowData($yesterday, $yesterday, $config->propertyId));
        } catch (Throwable $throwable) {
            return new GA4ReportsConnectionData(isConnected: false, problem: GA4ReportsProblem::of($throwable) ?? GA4ReportsProblem::Unreachable);
        }

        return new GA4ReportsConnectionData(isConnected: true, sessionsYesterday: array_sum(array_column($days, 'sessions')));
    }
}
