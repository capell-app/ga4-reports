<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Filament\Pages;

use BackedEnum;
use Capell\Admin\Enums\DashboardDateRangeEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Concerns\HasCapellPageShield;
use Capell\GA4Reports\Actions\ResolveGA4ReportsConfigAction;
use Capell\GA4Reports\Actions\SyncGA4ReportsMetricsAction;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsOverviewStatsFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsSetupStatusFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTopPagesFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTopPagesTableFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTrafficTrendFilamentWidget;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Route;
use Override;

final class GA4ReportsPage extends Page
{
    use HasCapellPageShield;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ChartBarSquare;

    protected static ?int $navigationSort = 2;

    protected string $view = 'capell-ga4-reports::filament.pages.ga4-reports';

    protected static ?string $slug = 'ga4-reports';

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-ga4-reports::widgets.ga4_reports');
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Reports;
    }

    #[Override]
    public function getTitle(): string
    {
        return __('capell-ga4-reports::widgets.ga4_reports');
    }

    #[Override]
    public function getSubheading(): string
    {
        return __('capell-ga4-reports::widgets.ga4_reports_hint');
    }

    /**
     * The page has no choice of period. The dashboard's default, this week, holds no finished day on a Monday.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function getWidgetData(): array
    {
        return ['dashboardPeriod' => DashboardDateRangeEnum::Last30Days->value];
    }

    #[Override]
    protected function getHeaderWidgets(): array
    {
        return [
            GA4ReportsOverviewStatsFilamentWidget::class,
            GA4ReportsTrafficTrendFilamentWidget::class,
            GA4ReportsTopPagesFilamentWidget::class,
            GA4ReportsSetupStatusFilamentWidget::class,
        ];
    }

    #[Override]
    protected function getFooterWidgets(): array
    {
        return [
            GA4ReportsTopPagesTableFilamentWidget::class,
        ];
    }

    /**
     * @return array<int, Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncNow')
                ->label(__('capell-ga4-reports::sync.sync_now'))
                ->icon('heroicon-o-arrow-path')
                ->action(fn (): null => $this->syncNow()),
            Action::make('settings')
                ->label(__('capell-ga4-reports::settings.title'))
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->url(static fn (): string => GA4ReportsSettingsPage::getUrl())
                // A panel whose pages were cached before the update has no such page yet.
                ->visible(static fn (): bool => GA4ReportsSettingsPage::canAccess() && Route::has(GA4ReportsSettingsPage::getRouteName())),
        ];
    }

    private function syncNow(): null
    {
        // The queued job would stop without a word, and the owner would wait for figures.
        if (! ResolveGA4ReportsConfigAction::run()->isConnected()) {
            Notification::make()
                ->title(__('capell-ga4-reports::sync.not_configured'))
                ->body(__('capell-ga4-reports::sync.not_configured_help'))
                ->warning()
                ->send();

            return null;
        }

        SyncGA4ReportsMetricsAction::dispatch();

        Notification::make()
            ->title(__('capell-ga4-reports::sync.queued'))
            ->success()
            ->send();

        return null;
    }
}
