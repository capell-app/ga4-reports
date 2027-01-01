<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Contracts\GA4ReportsDataClientInterface;
use Capell\GA4Reports\Data\GA4ReportsSyncResultData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Enums\GA4ReportsProblem;
use Capell\GA4Reports\Models\GA4ReportsPageMetric;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Capell\GA4Reports\Support\GA4ReportsDashboardCache;
use Capell\GA4Reports\Support\Insights\TellsWhenPageMetricsWereCut;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsJob;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * @method static GA4ReportsSyncResultData run()
 */
final class SyncGA4ReportsMetricsAction implements ShouldBeUnique
{
    use AsFake;
    use AsJob;
    use AsObject;

    public int $jobTries = 3;

    public int $jobTimeout = 180;

    /** Without an end, a worker that is stopped in the middle would block every later sync. */
    public int $jobUniqueFor = 3600;

    public function getJobUniqueId(): string
    {
        return 'ga4-reports-metrics-sync';
    }

    public function handle(): GA4ReportsSyncResultData
    {
        $window = BuildGA4ReportsWindowAction::run();

        if ($window === null) {
            return new GA4ReportsSyncResultData(false, __('capell-ga4-reports::sync.not_configured'));
        }

        /** @var GA4ReportsDataClientInterface $client */
        $client = resolve(GA4ReportsDataClientInterface::class);

        if (! $client->isConfigured()) {
            return new GA4ReportsSyncResultData(false, __('capell-ga4-reports::sync.not_configured'));
        }

        $lock = $this->acquireLock($window);

        if (! $lock instanceof Lock) {
            return new GA4ReportsSyncResultData(false, __('capell-ga4-reports::sync.already_running'));
        }

        $syncRun = GA4ReportsSyncRun::query()->create([
            'property_id' => $window->propertyId,
            'status' => 'running',
            'window_start' => $window->startsAt->toDateString(),
            'window_end' => $window->endsAt->toDateString(),
            'started_at' => Date::now(),
        ]);

        try {
            // Fetch the period before the window as well: the dashboard compares each period with the one before it.
            $fetchWindow = new GA4ReportsWindowData(
                startsAt: $window->startsAt->subDays((int) $window->startsAt->diffInDays($window->endsAt) + 1),
                endsAt: $window->endsAt,
                propertyId: $window->propertyId,
            );
            $dailyMetrics = $client->dailyMetrics($fetchWindow);
            $pageMetrics = $client->pageMetrics($fetchWindow);
            $pagesWereCut = $client instanceof TellsWhenPageMetricsWereCut && $client->pageMetricsWereCut();

            // Together or not at all, so a sync that stops half way leaves the last good figures.
            DB::transaction(static function () use ($dailyMetrics, $fetchWindow, $pageMetrics, $pagesWereCut): void {
                foreach ($dailyMetrics as $dailyMetric) {
                    PersistGA4ReportsDailyMetricAction::run($dailyMetric);
                }

                if ($pageMetrics === []) {
                    return;
                }

                // Google sent the whole period again: an address it no longer names would be counted beside the new ones.
                // When its answer was cut, the quiet pages are missing from it, so what is stored of them stays.
                if (! $pagesWereCut) {
                    GA4ReportsPageMetric::query()
                        ->where('property_id', $fetchWindow->propertyId)
                        // Bare dates, so that the index on them serves; up to the next day, as SQLite can keep a time with them.
                        ->where('metric_date', '>=', $fetchWindow->startsAt->toDateString())
                        ->where('metric_date', '<', $fetchWindow->endsAt->addDay()->toDateString())
                        ->delete();
                }

                foreach ($pageMetrics as $pageMetric) {
                    PersistGA4ReportsPageMetricAction::run($pageMetric);
                }
            });

            $syncRun->update([
                'status' => 'succeeded',
                'daily_rows' => count($dailyMetrics),
                'page_rows' => count($pageMetrics),
                'finished_at' => Date::now(),
            ]);

            GA4ReportsDashboardCache::flushForWindow($window);

            return new GA4ReportsSyncResultData(
                synced: true,
                message: __('capell-ga4-reports::sync.synced'),
                dailyRows: count($dailyMetrics),
                pageRows: count($pageMetrics),
            );
        } catch (Throwable $throwable) {
            $syncRun->update([
                'status' => 'failed',
                'error_message' => $this->errorMessage($throwable),
                'finished_at' => Date::now(),
            ]);

            return new GA4ReportsSyncResultData(false, __('capell-ga4-reports::sync.failed'));
        } finally {
            $lock->release();
        }
    }

    /** The problem goes first, so that the screen can say it in the reader's language. */
    private function errorMessage(Throwable $throwable): string
    {
        $problem = GA4ReportsProblem::of($throwable);
        $message = RedactGA4ReportsSyncErrorMessageAction::run($throwable);

        return $problem instanceof GA4ReportsProblem ? '[' . $problem->value . '] ' . $message : $message;
    }

    private function acquireLock(GA4ReportsWindowData $window): ?Lock
    {
        $seconds = config('capell-ga4-reports.sync_lock_seconds', 3600);
        $lockSeconds = is_numeric($seconds) ? max(60, (int) $seconds) : 3600;
        $lock = Cache::lock($this->lockKey($window), $lockSeconds);

        return $lock->get() ? $lock : null;
    }

    private function lockKey(GA4ReportsWindowData $window): string
    {
        return implode(':', [
            'capell-ga4-reports',
            'sync',
            $window->propertyId,
            $window->startsAt->toDateString(),
            $window->endsAt->toDateString(),
        ]);
    }
}
