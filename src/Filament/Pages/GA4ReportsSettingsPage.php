<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Filament\Pages;

use Capell\Admin\Actions\SaveSettingsAction;
use Capell\Admin\Filament\Pages\AbstractPackageSettingsPage;
use Capell\Admin\Filament\Pages\ExtensionsPage;
use Capell\GA4Reports\Actions\CheckGA4ReportsConnectionAction;
use Capell\GA4Reports\Actions\ForgetUnreadableGA4ReportsKeyAction;
use Capell\GA4Reports\Actions\ResolveGA4ReportsConfigAction;
use Capell\GA4Reports\Data\GA4ReportsConnectionData;
use Capell\GA4Reports\Enums\GA4ReportsProblem;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Capell\GA4Reports\Support\Insights\ServiceAccountKey;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Number;
use Override;

/**
 * Where an owner connects Google Analytics. Everything in a page's state goes to the browser, so the saved key is never
 * put into it, and one that was typed is taken out again as soon as it is saved.
 *
 * Not final: Rector would make beforeSave() and afterSave() private, and then saving fails.
 */
class GA4ReportsSettingsPage extends AbstractPackageSettingsPage
{
    private const string KEY = 'service_account_key';

    protected static string $settingsGroup = 'ga4_reports';

    protected static ?string $slug = 'extensions/ga4-reports/settings';

    /** The same people as before, when these settings opened from the list of extensions. */
    #[Override]
    public static function canAccess(): bool
    {
        return ExtensionsPage::canManageExtensions();
    }

    #[Override]
    public static function isConfigured(): bool
    {
        return ResolveGA4ReportsConfigAction::run()->isConnected();
    }

    #[Override]
    public static function getHubDescription(): string
    {
        return (string) __('capell-ga4-reports::settings.about');
    }

    #[Override]
    public function getSubheading(): string
    {
        return (string) __('capell-ga4-reports::settings.subheading');
    }

    #[Unexposed]
    public function removeKey(): void
    {
        ForgetUnreadableGA4ReportsKeyAction::run();
        SaveSettingsAction::run(GA4ReportsSettings::class, [self::KEY => null]);

        Notification::make('capell-ga4-reports-key-removed')
            ->title((string) __('capell-ga4-reports::settings.key_removed'))
            ->success()
            ->send();
    }

    #[Unexposed]
    public function checkConnection(): void
    {
        $config = ResolveGA4ReportsConfigAction::run();

        // Only what is saved is used at night, so only that is checked.
        if (
            filled($this->data[self::KEY] ?? null)
            || $this->typed('property_id') !== $config->propertyId
            || $this->typed('credentials_path') !== $config->credentialsPath
        ) {
            $this->tell('warning', 'save_first');

            return;
        }

        $this->tellConnection(CheckGA4ReportsConnectionAction::run(), $config->enabled);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Read without the key, so the page also opens when a saved one cannot be decrypted.
        $saved = resolve(GA4ReportsSettings::class)->getRepository()->getPropertiesInGroup(GA4ReportsSettings::group());
        $shown = array_diff_key(get_class_vars(GA4ReportsSettings::class), array_flip(GA4ReportsSettings::encrypted()));

        return [...$shown, ...array_intersect_key($saved, $shown)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $key = $data[self::KEY] ?? null;

        if (is_string($key) && $key !== '') {
            // Of the file, only the two values a sync needs are kept.
            $data[self::KEY] = ServiceAccountKey::parse($key)->toStoredText();
        }

        foreach (['property_id', 'credentials_path', 'sync_cron'] as $name) {
            if (array_key_exists($name, $data)) {
                // The settings hold text here, and an empty field hands back nothing.
                $data[$name] = is_scalar($data[$name]) ? trim((string) $data[$name]) : '';
            }
        }

        return $data;
    }

    protected function beforeSave(): void
    {
        ForgetUnreadableGA4ReportsKeyAction::run();
    }

    protected function afterSave(): void
    {
        $this->data[self::KEY] = null;
    }

    private function typed(string $name): string
    {
        $value = $this->data[$name] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function tellConnection(GA4ReportsConnectionData $connection, bool $enabled): void
    {
        if ($connection->problem instanceof GA4ReportsProblem) {
            $this->tell('danger', 'no_figures', $connection->problem->sentence());

            return;
        }

        if (! $connection->isConnected) {
            $this->tell('warning', 'incomplete');

            return;
        }

        $this->tell('success', 'connected', implode(' ', array_filter([
            (string) __('capell-ga4-reports::settings.check.sessions', ['count' => (string) Number::format($connection->sessionsYesterday, locale: app()->getLocale())]),
            $enabled ? null : (string) __('capell-ga4-reports::settings.check.switch_on'),
        ])));
    }

    private function tell(string $status, string $key, ?string $body = null): void
    {
        Notification::make('capell-ga4-reports-check-' . $key)
            ->title((string) __('capell-ga4-reports::settings.check.' . $key))
            ->body(e($body ?? (string) __('capell-ga4-reports::settings.check.' . $key . '_body')))
            ->status($status)
            ->persistent()
            ->send();
    }
}
