# GA4 Reports

<!-- prettier-ignore-start -->

## What This Plugin Adds

GA4 Reports is an **Available**, **Schema-owning** Capell package in the **Capell Marketing & Growth** product group. It ships as `capell-app/ga4-reports` and extends these surfaces: admin, console.

GA4 Reports synchronizes Google Analytics 4 metrics into local daily, page, and sync-run records for cached admin reporting.

Administrators configure the property and credentials, then review overview metrics, traffic trends, top pages, setup state, and sync freshness from the admin page and widgets.

Status details:

- Status: Available
- Tier: premium
- Bundle: marketing-growth
- Composer package: `capell-app/ga4-reports`
- Namespace: `Capell\GA4Reports`
- Theme key: not applicable

## Why It Matters

**For developers:** A replaceable data-client contract and focused sync and report Actions keep external API calls off the admin render path.

**For teams:** Content and marketing teams can read recent traffic and page performance beside their CMS work and use sync history to judge whether the snapshot is current.

## Screens And Workflow

Screenshot contract: `docs/screenshots.json`.

![GA4 Reports dashboard page](docs/screenshots/ga4-reports-dashboard-page.png)

![GA4 Reports setup status widget](docs/screenshots/ga4-reports-setup-status.png)

- GA4 Reports dashboard page (admin, required evidence).
- GA4 Reports setup status widget (admin, required evidence).
- GA4 Reports settings (admin, required evidence).
- GA4 Reports top pages detail (admin, supplementary evidence).
- GA4 Reports dashboard page with admin sidebar menu open (admin, supplementary evidence).

## Technical Shape

### Service providers

- `Capell\GA4Reports\Providers\GA4ReportsServiceProvider`
- `Capell\GA4Reports\Providers\AdminServiceProvider`

### Config files

- `packages/ga4-reports/config/capell-ga4-reports.php`

### Migrations

- `packages/ga4-reports/database/migrations/2026_05_10_190852_01_create_ga4_reports_daily_metrics_table.php`
- `packages/ga4-reports/database/migrations/2026_05_10_190852_02_create_ga4_reports_page_metrics_table.php`
- `packages/ga4-reports/database/migrations/2026_05_10_190852_03_create_ga4_reports_sync_runs_table.php`

### Settings migrations

- `packages/ga4-reports/database/settings/2026_05_10_190853_01_create_ga4_reports_settings.php`
- `packages/ga4-reports/database/settings/2026_10_02_000001_add_ga4_reports_sync_cron.php`

### Settings classes

- `GA4ReportsSettings`
- `GA4ReportsSettingsMigrationProvider`

### Models

- `GA4ReportsDailyMetric`
- `GA4ReportsPageMetric`
- `GA4ReportsSyncRun`

### Filament classes

- `GA4ReportsPage`
- `GA4ReportsDashboardSettingsContributor`
- `GA4ReportsSettingsSchema`
- `BuildsGA4ReportsDashboardWindow`
- `GA4ReportsOverviewStatsFilamentWidget`
- `GA4ReportsSetupStatusFilamentWidget`
- `GA4ReportsTopPagesFilamentWidget`
- `GA4ReportsTopPagesTableFilamentWidget`
- `GA4ReportsTrafficTrendFilamentWidget`

### Extension contracts

- `GA4ReportsDataClientInterface`

### Actions

- `BuildGA4ReportsDigestAction`
- `BuildGA4ReportsOverviewAction`
- `BuildGA4ReportsTrendAction`
- `BuildGA4ReportsWindowAction`
- `BuildTopGA4ReportsPagesAction`
- `CheckGA4ReportsCredentialsPathAction`
- `ExportGA4ReportsDigestCsvAction`
- `PersistGA4ReportsDailyMetricAction`
- `PersistGA4ReportsPageMetricAction`
- `PruneGA4ReportsSyncRunsAction`
- `RedactGA4ReportsSyncErrorMessageAction`
- `ResolveGA4ReportsConfigAction`
- `SyncGA4ReportsMetricsAction`

### Data objects

- `GA4ReportsConfigData`
- `GA4ReportsCredentialsStatusData`
- `GA4ReportsDailyMetricData`
- `GA4ReportsDigestData`
- `GA4ReportsOverviewData`
- `GA4ReportsPageMetricData`
- `GA4ReportsSyncResultData`
- `GA4ReportsTopPageData`
- `GA4ReportsTrendPointData`
- `GA4ReportsWindowData`

### Command signatures

- `capell:ga4-reports-doctor`
- `capell:ga4-reports-prune`
- `capell:ga4-reports-sync`
- `ga4-reports:sync`

### Scheduled commands

- `capell:ga4-reports-prune (daily; package registered)`
- `capell:ga4-reports-sync (package registered)`

### Console command classes

- `GA4ReportsDoctorCommand`
- `PruneGA4ReportsSyncRunsCommand`
- `SyncGA4ReportsCommand`

### Manifest contributions

- `admin-page: Capell\GA4Reports\Manifest\GA4ReportsAdminPageContribution`
- `console-command: Capell\GA4Reports\Manifest\GA4ReportsConsoleCommandsContribution`
- `dashboard-widget: Capell\GA4Reports\Manifest\GA4ReportsDashboardFilamentWidgetsContribution`
- `health-check: Capell\GA4Reports\Manifest\GA4ReportsHealthContribution`
- `model: Capell\GA4Reports\Manifest\GA4ReportsModelsContribution`
- `overview-stat: Capell\GA4Reports\Manifest\GA4ReportsOverviewStatsContribution`
- `scheduled-job: Capell\GA4Reports\Manifest\GA4ReportsRetentionScheduleContribution`
- `scheduled-job: Capell\GA4Reports\Manifest\GA4ReportsScheduledSyncContribution`
- `setting: Capell\GA4Reports\Manifest\GA4ReportsSettingsContribution`

### Health checks

- `Capell\GA4Reports\Health\Ga4ReportsHealthCheck`

### Blade views

- `packages/ga4-reports/resources/views/filament/pages/ga4-reports.blade.php`

### Cache tags

- `ga4-reports`


## Data Model

- Required tables: `ga4_reports_sync_runs`, `ga4_reports_daily_metrics`, `ga4_reports_page_metrics`.
- Models: `GA4ReportsDailyMetric`, `GA4ReportsPageMetric`, `GA4ReportsSyncRun`.
- Migration files: `2026_05_10_190852_01_create_ga4_reports_daily_metrics_table.php`, `2026_05_10_190852_02_create_ga4_reports_page_metrics_table.php`, `2026_05_10_190852_03_create_ga4_reports_sync_runs_table.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: retention is scheduled through `capell:ga4-reports-prune` (daily; registered by the package provider).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`.
- Admin navigation: declares `admin-page: GA4ReportsAdminPageContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `dashboard-widget: GA4ReportsDashboardFilamentWidgetsContribution`, `overview-stat: GA4ReportsOverviewStatsContribution`.
- Permissions: `View:GA4ReportsPage`; Shield-generated page permissions for `Capell\GA4Reports\Filament\Pages\GA4ReportsPage` (names and grants depend on host Shield configuration).
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: `config/capell-ga4-reports.php`.
- Settings: `Capell\GA4Reports\Settings\GA4ReportsSettings`.
- Queues or schedules: scheduled commands `capell:ga4-reports-prune (daily; package registered)`, `capell:ga4-reports-sync (package registered)`.
- Cache tags: `ga4-reports`.
- Commands: `capell:ga4-reports-doctor`, `capell:ga4-reports-prune`, `capell:ga4-reports-sync`, `ga4-reports:sync`.

## Common Pitfalls

- Keep required Capell packages on compatible v4 releases: `capell-app/admin`, `capell-app/core`.
- Run migrations before opening package resources or public routes.
- Review package configuration before production-like verification: `config/capell-ga4-reports.php`, `Capell\GA4Reports\Settings\GA4ReportsSettings`.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:ga4-reports-prune (daily; package registered)`, `capell:ga4-reports-sync (package registered)`.
- Custom write integrations must preserve invalidation for `ga4-reports` cache tags.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package health check reports a problem | Package configuration or runtime dependencies are not ready | Run `php artisan capell:ga4-reports-doctor` | Follow the reported checks, then rerun the doctor command |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |

## Quick Start

1. Install the package: `composer require capell-app/ga4-reports`.
2. Open the package admin surface at `/admin/ga4-reports` and confirm GA4 Reports is available.

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-ga4-reports.php`](config/capell-ga4-reports.php).
- [Troubleshooting](#troubleshooting)
- [Screenshot contract](docs/screenshots.json)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)

<!-- prettier-ignore-end -->
