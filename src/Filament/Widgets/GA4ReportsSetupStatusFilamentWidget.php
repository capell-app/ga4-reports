<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Filament\Widgets;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\GA4Reports\Actions\BuildGA4ReportsOverviewAction;
use Capell\GA4Reports\Actions\DescribeGA4ReportsKeyAction;
use Capell\GA4Reports\Actions\ResolveGA4ReportsConfigAction;
use Capell\GA4Reports\Enums\GA4ReportsProblem;
use Capell\GA4Reports\Filament\Widgets\Concerns\BuildsGA4ReportsDashboardWindow;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Collection;
use Override;

final class GA4ReportsSetupStatusFilamentWidget extends BaseWidget implements CapellFilamentWidgetContract
{
    use BuildsGA4ReportsDashboardWindow;
    use GatedByRoleAndSettings;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['administrator', 'super_admin'];

    protected static string $settingsKey = 'ga4_reports_sync_status';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = ['md' => 1];

    protected static ?int $sort = 24;

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => $this->getRecords())
            ->queryStringIdentifier('ga4-reports-sync-status')
            ->paginated(false)
            ->searchable(false)
            ->heading(__('capell-ga4-reports::widgets.sync_status'))
            ->columns([
                TextColumn::make('label')
                    ->label(__('capell-ga4-reports::widgets.metric')),
                TextColumn::make('value')
                    ->label(__('capell-ga4-reports::widgets.value')),
            ]);
    }

    /**
     * @return Collection<array-key, mixed>
     */
    private function getRecords(): Collection
    {
        $config = ResolveGA4ReportsConfigAction::run();
        $latestRun = GA4ReportsSyncRun::query()->where('property_id', $config->propertyId)->latest('started_at')->latest('id')->first();
        $credentialsStatus = DescribeGA4ReportsKeyAction::run($config);

        $records = collect([
            [
                'id' => 'observations',
                'label' => (string) __('capell-ga4-reports::widgets.observations'),
                'value' => BuildGA4ReportsOverviewAction::run($this->getGA4ReportsWindow())->availabilityLabel(),
            ],
            [
                'id' => 'configured',
                'label' => (string) __('capell-ga4-reports::widgets.configured'),
                'value' => $config->isConnected()
                    ? (string) __('capell-ga4-reports::widgets.yes')
                    : (string) __('capell-ga4-reports::widgets.no'),
            ],
            [
                'id' => 'property-id',
                'label' => (string) __('capell-ga4-reports::settings.property_id'),
                'value' => $config->propertyId !== '' ? (string) $config->propertyId : (string) __('capell-ga4-reports::widgets.not_set'),
            ],
            [
                'id' => 'credentials-status',
                'label' => (string) __('capell-ga4-reports::widgets.credentials_status'),
                'value' => (string) __($credentialsStatus->messageKey),
            ],
            [
                'id' => 'last-sync',
                'label' => (string) __('capell-ga4-reports::widgets.last_sync'),
                'value' => $latestRun instanceof GA4ReportsSyncRun && $latestRun->finished_at !== null
                    ? $latestRun->finished_at->toDateTimeString()
                    : (string) __('capell-ga4-reports::widgets.never'),
            ],
            [
                'id' => 'last-status',
                'label' => (string) __('capell-ga4-reports::widgets.last_status'),
                'value' => $latestRun instanceof GA4ReportsSyncRun ? $this->statusLabel($latestRun->status) : (string) __('capell-ga4-reports::widgets.not_available'),
            ],
        ]);

        if (
            $latestRun instanceof GA4ReportsSyncRun
            && $latestRun->status === 'failed'
            && is_string($latestRun->error_message)
            && trim($latestRun->error_message) !== ''
        ) {
            $records->push([
                'id' => 'last-error',
                'label' => (string) __('capell-ga4-reports::widgets.last_error'),
                'value' => GA4ReportsProblem::sentenceFor($latestRun->error_message),
            ]);
        }

        return $records;
    }

    private function statusLabel(string $status): string
    {
        return in_array($status, ['running', 'succeeded', 'failed'], true) ? (string) __('capell-ga4-reports::widgets.status_' . $status) : $status;
    }
}
