<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static GA4ReportsWindowData|null run(?CarbonImmutable $startsAt = null, ?CarbonImmutable $endsAt = null)
 */
final class BuildGA4ReportsWindowAction
{
    use AsFake;
    use AsObject;

    public function handle(?CarbonImmutable $startsAt = null, ?CarbonImmutable $endsAt = null): ?GA4ReportsWindowData
    {
        $config = ResolveGA4ReportsConfigAction::run();

        if (! $config->enabled || $config->propertyId === '') {
            return null;
        }

        // GA4 data is only synced up to yesterday, so a window never runs into today or the future.
        // Counting those days as expected would keep every comparison permanently incomplete.
        $latestSyncedDay = Date::now()->toImmutable()->subDay()->startOfDay();
        $endDate = $endsAt === null || $endsAt->startOfDay()->greaterThan($latestSyncedDay)
            ? $latestSyncedDay
            : $endsAt->startOfDay();
        $startDate = $startsAt ?? $endDate->subDays($config->syncDays - 1)->startOfDay();

        return new GA4ReportsWindowData(
            startsAt: $startDate,
            endsAt: $endDate,
            propertyId: $config->propertyId,
        );
    }
}
