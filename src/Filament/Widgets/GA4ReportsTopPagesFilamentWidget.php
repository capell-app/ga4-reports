<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Filament\Widgets;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\GA4Reports\Actions\BuildTopGA4ReportsPagesAction;
use Capell\GA4Reports\Data\GA4ReportsTopPageData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Capell\GA4Reports\Filament\Widgets\Concerns\BuildsGA4ReportsDashboardWindow;
use Capell\GA4Reports\Support\SignedNumber;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Override;

final class GA4ReportsTopPagesFilamentWidget extends BaseWidget implements CapellFilamentWidgetContract
{
    use BuildsGA4ReportsDashboardWindow;
    use GatedByRoleAndSettings;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['administrator', 'super_admin'];

    protected static string $settingsKey = 'ga4_reports_top_pages';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = ['lg' => 2];

    protected static ?int $sort = 23;

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => $this->getRecords())
            ->queryStringIdentifier('ga4-reports-top-pages')
            ->paginated(false)
            ->searchable(false)
            ->heading(__('capell-ga4-reports::widgets.top_pages'))
            ->columns([
                TextColumn::make('page_path')
                    ->label(__('capell-ga4-reports::widgets.page_path')),
                TextColumn::make('page_title')
                    ->label(__('capell-ga4-reports::widgets.page_title')),
                TextColumn::make('screen_page_views')
                    ->label(__('capell-ga4-reports::widgets.screen_page_views'))
                    ->numeric(),
                TextColumn::make('comparison')
                    ->label(__('capell-ga4-reports::widgets.comparison')),
                TextColumn::make('sessions')
                    ->label(__('capell-ga4-reports::widgets.sessions'))
                    ->numeric(),
                TextColumn::make('total_users')
                    ->label(__('capell-ga4-reports::widgets.total_users'))
                    ->numeric(),
                TextColumn::make('conversions')
                    ->label(__('capell-ga4-reports::widgets.conversions'))
                    ->numeric(),
            ]);
    }

    /**
     * @return Collection<int, array{id: string, page_path: string, page_title: string|null, screen_page_views: int, sessions: int, total_users: int, conversions: int, comparison: string}>
     */
    private function getRecords(): Collection
    {
        $window = $this->getGA4ReportsWindow();
        $previousWindow = $window instanceof GA4ReportsWindowData ? $this->getPreviousGA4ReportsWindow($window) : null;
        $previousPages = $previousWindow instanceof GA4ReportsWindowData
            ? collect(BuildTopGA4ReportsPagesAction::run($previousWindow, 100))
                ->keyBy(fn (GA4ReportsTopPageData $page): string => $page->pagePath)
            : collect();

        return collect(BuildTopGA4ReportsPagesAction::run($window, 10))
            ->map(fn (GA4ReportsTopPageData $page, int $index): array => [
                'id' => 'ga4-reports-page-' . $index,
                'page_path' => $page->pagePath,
                'page_title' => $page->pageTitle,
                'screen_page_views' => $page->screenPageViews,
                'sessions' => $page->sessions,
                'total_users' => $page->totalUsers,
                'conversions' => $page->conversions,
                'comparison' => $this->formatDelta($page->screenPageViews, $previousPages->get($page->pagePath)->screenPageViews ?? 0),
            ])
            ->values();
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
}
