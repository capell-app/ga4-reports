<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Providers;

use Capell\Admin\Contracts\DashboardSettingsContributor;
use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Data\MarketingStudioActionData;
use Capell\Admin\Enums\DashboardEnum;
use Capell\Admin\Enums\MarketingStudioSectionEnum;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Core\Actions\Install\RegisterProviderCommandsInCurrentProcessAction;
use Capell\Core\Support\Packages\RegistersInstalledRuntime;
use Capell\GA4Reports\Actions\BuildGA4ReportsOverviewAction;
use Capell\GA4Reports\Actions\BuildGA4ReportsWindowAction;
use Capell\GA4Reports\Console\Commands\GA4ReportsDoctorCommand;
use Capell\GA4Reports\Console\Commands\PruneGA4ReportsSyncRunsCommand;
use Capell\GA4Reports\Console\Commands\SyncGA4ReportsCommand;
use Capell\GA4Reports\Data\GA4ReportsOverviewData;
use Capell\GA4Reports\Filament\Pages\GA4ReportsPage;
use Capell\GA4Reports\Filament\Pages\GA4ReportsSettingsPage;
use Capell\GA4Reports\Filament\Settings\Contributors\GA4ReportsDashboardSettingsContributor;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsSetupStatusFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTopPagesFilamentWidget;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsTrafficTrendFilamentWidget;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Override;
use Throwable;

final class AdminServiceProvider extends ServiceProvider
{
    use RegistersInstalledRuntime;

    #[Override]
    public function register(): void
    {
        $this->registerInstalledRuntime(GA4ReportsServiceProvider::$packageName, 'admin');
    }

    protected function bootInstalledRuntime(): void
    {
        $this
            ->registerDashboardSettingsContributor()
            ->registerCommands()
            ->registerPages()
            ->registerOverviewStats()
            ->registerDashboardFilamentWidgets()
            ->registerMarketingStudioActions()
            ->registerSchedule();
    }

    private function registerDashboardSettingsContributor(): self
    {
        $this->app->tag([GA4ReportsDashboardSettingsContributor::class], DashboardSettingsContributor::TAG);

        return $this;
    }

    private function registerCommands(): self
    {
        if (! $this->app->runningInConsole()) {
            return $this;
        }

        $commands = [SyncGA4ReportsCommand::class, PruneGA4ReportsSyncRunsCommand::class, GA4ReportsDoctorCommand::class];
        RegisterProviderCommandsInCurrentProcessAction::run(function () use ($commands): void {
            $this->commands($commands);
        });

        return $this;
    }

    private function registerPages(): self
    {
        CapellAdmin::registerExtensionPage(GA4ReportsServiceProvider::$packageName, GA4ReportsPage::class);
        // The panel finds a package's pages by itself, but leaves out the ones that extend a settings page. This one is the
        // only place for these settings: a form in the list of extensions could not check the connection or remove the key.
        CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::page(GA4ReportsSettingsPage::class));

        return $this;
    }

    private function registerDashboardFilamentWidgets(): self
    {
        CapellAdmin::registerDashboardFilamentWidget(GA4ReportsTrafficTrendFilamentWidget::class, DashboardEnum::Main, DashboardEnum::MarketingStudio);
        CapellAdmin::registerDashboardFilamentWidget(GA4ReportsTopPagesFilamentWidget::class, DashboardEnum::Main, DashboardEnum::MarketingStudio);
        CapellAdmin::registerDashboardFilamentWidget(GA4ReportsSetupStatusFilamentWidget::class, DashboardEnum::Main, DashboardEnum::MarketingStudio);

        return $this;
    }

    private function registerMarketingStudioActions(): self
    {
        CapellAdmin::registerMarketingStudioAction(new MarketingStudioActionData(
            key: 'ga4-reports.performance',
            label: fn (): string => GA4ReportsPage::getNavigationLabel(),
            url: fn (): string => GA4ReportsPage::getUrl(),
            section: MarketingStudioSectionEnum::Performance,
            icon: 'heroicon-o-chart-bar-square',
            sort: 10,
        ));

        return $this;
    }

    private function registerOverviewStats(): self
    {
        CapellAdmin::registerOverviewStat(
            key: 'ga4_reports_overview',
            label: fn (): string => __('capell-ga4-reports::widgets.screen_page_views'),
            value: fn (): string => $this->overviewValue('screenPageViews'),
            group: fn (): string => __('capell-ga4-reports::settings.fieldset'),
            sort: 120,
            settingsLabel: fn (): string => __('capell-ga4-reports::widgets.overview'),
        );

        CapellAdmin::registerOverviewStat(
            key: 'ga4_reports_overview.sessions',
            label: fn (): string => __('capell-ga4-reports::widgets.sessions'),
            value: fn (): string => $this->overviewValue('sessions'),
            group: fn (): string => __('capell-ga4-reports::settings.fieldset'),
            sort: 121,
            settingsKey: 'ga4_reports_overview',
            settingsLabel: fn (): string => __('capell-ga4-reports::widgets.overview'),
        );

        CapellAdmin::registerOverviewStat(
            key: 'ga4_reports_overview.engagement_rate',
            label: fn (): string => __('capell-ga4-reports::widgets.engagement_rate'),
            value: fn (): string => $this->overviewValue('engagementRate'),
            group: fn (): string => __('capell-ga4-reports::settings.fieldset'),
            sort: 122,
            settingsKey: 'ga4_reports_overview',
            settingsLabel: fn (): string => __('capell-ga4-reports::widgets.overview'),
        );

        return $this;
    }

    private function overviewValue(string $metric): string
    {
        $overview = $this->ga4Overview();
        if (! $overview->hasObservations()) {
            return $overview->availabilityLabel();
        }

        $value = match ($metric) {
            'screenPageViews' => (string) $overview->screenPageViews,
            'sessions' => (string) $overview->sessions,
            default => (string) Number::format($overview->engagementRate * 100, precision: 1, locale: app()->getLocale()) . '%',
        };

        return $overview->hasCompleteCoverage() ? $value : (string) __('capell-ga4-reports::widgets.partial_value', [
            'value' => $value, 'observed' => $overview->observedDays, 'expected' => $overview->expectedDays,
        ]);
    }

    private function ga4Overview(): GA4ReportsOverviewData
    {
        $now = CarbonImmutable::now();
        $window = BuildGA4ReportsWindowAction::run(
            startsAt: $now->startOfWeek(),
            endsAt: $now->endOfWeek(),
        );

        return BuildGA4ReportsOverviewAction::run($window);
    }

    private function registerSchedule(): self
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $overlapMinutes = config('capell-ga4-reports.sync_overlap_minutes', 120);

            $schedule
                ->command('capell:ga4-reports-sync')
                ->cron($this->syncCronExpression())
                ->withoutOverlapping(is_numeric($overlapMinutes) ? max(1, (int) $overlapMinutes) : 120)
                ->onOneServer();
            $schedule
                ->command('capell:ga4-reports-prune')
                ->daily()
                ->withoutOverlapping()
                ->onOneServer();
        });

        return $this;
    }

    private function syncCronExpression(): string
    {
        try {
            /** @var GA4ReportsSettings $settings */
            $settings = resolve(GA4ReportsSettings::class);
            $syncCron = trim($settings->sync_cron);

            // Laravel stops the whole schedule at a word it cannot read, so a stored one never reaches it.
            if (CronExpression::isValidExpression($syncCron)) {
                return $syncCron;
            }
        } catch (Throwable) {
            // Fall through to config for early boot or un-migrated hosts.
        }

        $configured = config('capell-ga4-reports.sync_cron', '0 2 * * *');
        $syncCron = is_string($configured) ? trim($configured) : '';

        return CronExpression::isValidExpression($syncCron) ? $syncCron : '0 2 * * *';
    }
}
