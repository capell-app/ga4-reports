<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Data;

use Spatie\LaravelData\Data;

final class GA4ReportsOverviewData extends Data
{
    public function __construct(
        public readonly int $totalUsers,
        public readonly int $sessions,
        public readonly int $screenPageViews,
        public readonly int $eventCount,
        public readonly int $conversions,
        public readonly float $engagementRate,
        public readonly float $averageSessionDuration,
        public readonly int $observedDays = 0,
        public readonly int $expectedDays = 0,
        public readonly string $availability = 'disabled',
    ) {}

    public function hasObservations(): bool
    {
        return $this->observedDays > 0;
    }

    public function hasCompleteCoverage(): bool
    {
        return $this->observedDays > 0 && $this->observedDays === $this->expectedDays;
    }

    public function availabilityLabel(): string
    {
        return (string) __('capell-ga4-reports::widgets.observation_' . $this->availability, [
            'observed' => $this->observedDays, 'expected' => $this->expectedDays,
        ]);
    }
}
