<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Data\GA4ReportsOverviewData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Models\GA4ReportsDailyMetric;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Capell\GA4Reports\Support\GA4ReportsDashboardCache;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static GA4ReportsOverviewData run(?GA4ReportsWindowData $window = null)
 */
final class BuildGA4ReportsOverviewAction
{
    use AsFake;
    use AsObject;

    public function handle(?GA4ReportsWindowData $window = null): GA4ReportsOverviewData
    {
        $resolvedWindow = $window ?? BuildGA4ReportsWindowAction::run();

        if ($resolvedWindow === null) {
            $config = ResolveGA4ReportsConfigAction::run();

            return new GA4ReportsOverviewData(0, 0, 0, 0, 0, 0.0, 0.0, availability: $config->enabled ? 'connect' : 'disabled');
        }

        return GA4ReportsDashboardCache::rememberOverview(
            $resolvedWindow,
            fn (): GA4ReportsOverviewData => $this->build($resolvedWindow),
        );
    }

    private function build(GA4ReportsWindowData $window): GA4ReportsOverviewData
    {
        $query = GA4ReportsDailyMetric::query()
            ->where('property_id', $window->propertyId)
            ->whereDate('metric_date', '>=', $window->startsAt->toDateString())
            ->whereDate('metric_date', '<=', $window->endsAt->toDateString());

        $observedDays = (clone $query)->distinct()->count('metric_date');
        $expectedDays = max(0, (int) $window->startsAt->startOfDay()->diffInDays($window->endsAt->startOfDay(), false) + 1);
        $latestRun = GA4ReportsSyncRun::query()->where('property_id', $window->propertyId)->latest('started_at')->latest('id')->first();
        $availability = $observedDays > 0
            ? ($observedDays === $expectedDays ? 'available' : 'partial')
            : ($latestRun === null
                ? (GA4ReportsDailyMetric::query()->where('property_id', $window->propertyId)->exists() ? 'empty' : 'never_synced')
                : ($latestRun->status === 'failed' ? 'failed' : ($expectedDays === 0 ? 'pending' : 'empty')));

        $sessions = (int) (clone $query)->sum('sessions');
        $engagedSessions = (int) (clone $query)->sum('engaged_sessions');

        return new GA4ReportsOverviewData(
            totalUsers: (int) (clone $query)->sum('total_users'),
            sessions: $sessions,
            screenPageViews: (int) (clone $query)->sum('screen_page_views'),
            eventCount: (int) (clone $query)->sum('event_count'),
            conversions: (int) (clone $query)->sum('conversions'),
            engagementRate: $sessions === 0 ? 0.0 : round($engagedSessions / $sessions, 4),
            averageSessionDuration: $this->averageSessionDuration($query, $sessions),
            observedDays: $observedDays,
            expectedDays: $expectedDays,
            availability: $availability,
        );
    }

    /**
     * @param  Builder<GA4ReportsDailyMetric>  $query
     */
    private function averageSessionDuration(Builder $query, int $sessions): float
    {
        if ($sessions === 0) {
            return 0.0;
        }

        $weightedDuration = (clone $query)->get()
            ->sum(fn (GA4ReportsDailyMetric $metric): float => $metric->average_session_duration * $metric->sessions);

        return round($weightedDuration / $sessions, 2);
    }
}
