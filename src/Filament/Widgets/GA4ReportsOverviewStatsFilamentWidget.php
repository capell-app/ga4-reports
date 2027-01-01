<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Filament\Widgets;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\GA4Reports\Actions\BuildGA4ReportsOverviewAction;
use Capell\GA4Reports\Data\GA4ReportsOverviewData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Filament\Widgets\Concerns\BuildsGA4ReportsDashboardWindow;
use Capell\GA4Reports\Support\SignedNumber;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Override;

final class GA4ReportsOverviewStatsFilamentWidget extends BaseWidget implements CapellFilamentWidgetContract
{
    use BuildsGA4ReportsDashboardWindow;
    use GatedByRoleAndSettings;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['administrator', 'super_admin'];

    protected static string $settingsKey = 'ga4_reports_overview';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 21;

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => $this->getRecords())
            ->queryStringIdentifier('ga4-reports-overview')
            ->paginated(false)
            ->searchable(false)
            ->heading(__('capell-ga4-reports::widgets.overview'))
            ->description(fn (): string => BuildGA4ReportsOverviewAction::run($this->getGA4ReportsWindow())->availabilityLabel())
            ->columns([
                TextColumn::make('label')
                    ->label(__('capell-ga4-reports::widgets.metric')),
                TextColumn::make('value')
                    ->label(__('capell-ga4-reports::widgets.value')),
                TextColumn::make('comparison')
                    ->label(__('capell-ga4-reports::widgets.comparison')),
            ]);
    }

    /**
     * @return Collection<int, array{id: string, label: string, value: string, comparison: string}>
     */
    private function getRecords(): Collection
    {
        $window = $this->getGA4ReportsWindow();
        $overview = BuildGA4ReportsOverviewAction::run($window);
        $previousWindow = $window instanceof GA4ReportsWindowData ? $this->getPreviousGA4ReportsWindow($window) : null;
        $previousOverview = $previousWindow instanceof GA4ReportsWindowData
            ? BuildGA4ReportsOverviewAction::run($previousWindow)
            : new GA4ReportsOverviewData(0, 0, 0, 0, 0, 0.0, 0.0);

        $canCompare = $overview->hasCompleteCoverage() && $previousOverview->hasCompleteCoverage();

        return collect([
            [
                'id' => 'screen-page-views',
                'label' => (string) __('capell-ga4-reports::widgets.screen_page_views'),
                'value' => (string) Number::format($overview->screenPageViews, precision: 0, locale: app()->getLocale()),
                'comparison' => $this->formatDelta($overview->screenPageViews, $previousOverview->screenPageViews),
            ],
            [
                'id' => 'sessions',
                'label' => (string) __('capell-ga4-reports::widgets.sessions'),
                'value' => (string) Number::format($overview->sessions, precision: 0, locale: app()->getLocale()),
                'comparison' => $this->formatDelta($overview->sessions, $previousOverview->sessions),
            ],
            [
                'id' => 'total-users',
                'label' => (string) __('capell-ga4-reports::widgets.total_users'),
                'value' => (string) Number::format($overview->totalUsers, precision: 0, locale: app()->getLocale()),
                'comparison' => $this->formatDelta($overview->totalUsers, $previousOverview->totalUsers),
            ],
            [
                'id' => 'events',
                'label' => (string) __('capell-ga4-reports::widgets.events'),
                'value' => (string) Number::format($overview->eventCount, precision: 0, locale: app()->getLocale()),
                'comparison' => $this->formatDelta($overview->eventCount, $previousOverview->eventCount),
            ],
            [
                'id' => 'engagement-rate',
                'label' => (string) __('capell-ga4-reports::widgets.engagement_rate'),
                'value' => (string) Number::format($overview->engagementRate * 100, precision: 1, locale: app()->getLocale()) . '%',
                'comparison' => $this->formatPercentagePointDelta($overview->engagementRate, $previousOverview->engagementRate),
            ],
            [
                'id' => 'average-session-duration',
                'label' => (string) __('capell-ga4-reports::widgets.average_session_duration'),
                'value' => $this->formatSeconds($overview->averageSessionDuration),
                'comparison' => $this->formatSecondsDelta($overview->averageSessionDuration, $previousOverview->averageSessionDuration),
            ],
            [
                'id' => 'conversions',
                'label' => (string) __('capell-ga4-reports::widgets.conversions'),
                'value' => (string) Number::format($overview->conversions, precision: 0, locale: app()->getLocale()),
                'comparison' => $this->formatDelta($overview->conversions, $previousOverview->conversions),
            ],
        ])->map(static function (array $record) use ($overview, $canCompare): array {
            if (! $overview->hasObservations()) {
                $record['value'] = '—';
            }

            if (! $canCompare) {
                $record['comparison'] = (string) __('capell-ga4-reports::widgets.comparison_unavailable');
            }

            return $record;
        });
    }

    private function formatDelta(int $current, int $previous): string
    {
        if ($previous === 0) {
            return $current === 0
                ? (string) __('capell-ga4-reports::widgets.no_change')
                : __('capell-ga4-reports::widgets.new_since_previous', ['value' => (string) Number::format($current, precision: 0, locale: app()->getLocale())]);
        }

        $change = (($current - $previous) / $previous) * 100;

        return SignedNumber::format($change) . '%';
    }

    private function formatPercentagePointDelta(float $current, float $previous): string
    {
        $change = ($current - $previous) * 100;

        return SignedNumber::format($change) . ' pp';
    }

    private function formatSeconds(float $seconds): string
    {
        return (string) Number::format($seconds, precision: 1, locale: app()->getLocale()) . 's';
    }

    private function formatSecondsDelta(float $current, float $previous): string
    {
        $change = $current - $previous;

        if (abs($change) < 0.05) {
            return (string) __('capell-ga4-reports::widgets.no_change');
        }

        return SignedNumber::format($change) . 's';
    }
}
