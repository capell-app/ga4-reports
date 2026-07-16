<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Data\GA4ReportsDigestData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static GA4ReportsDigestData|null run(?GA4ReportsWindowData $window = null, int $topPageLimit = 10)
 */
final class BuildGA4ReportsDigestAction
{
    use AsFake;
    use AsObject;

    public function handle(?GA4ReportsWindowData $window = null, int $topPageLimit = 10): ?GA4ReportsDigestData
    {
        $resolvedWindow = $window ?? BuildGA4ReportsWindowAction::run();

        if (! $resolvedWindow instanceof GA4ReportsWindowData) {
            return null;
        }

        return new GA4ReportsDigestData(
            window: $resolvedWindow,
            overview: BuildGA4ReportsOverviewAction::run($resolvedWindow),
            trend: BuildGA4ReportsTrendAction::run($resolvedWindow),
            topPages: BuildTopGA4ReportsPagesAction::run($resolvedWindow, $topPageLimit),
        );
    }
}
