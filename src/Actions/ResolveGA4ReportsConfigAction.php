<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Data\GA4ReportsConfigData;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Illuminate\Contracts\Encryption\DecryptException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * @method static GA4ReportsConfigData run()
 */
final class ResolveGA4ReportsConfigAction
{
    use AsFake;
    use AsObject;

    public function handle(): GA4ReportsConfigData
    {
        try {
            /** @var GA4ReportsSettings $settings */
            $settings = resolve(GA4ReportsSettings::class);

            return $this->fromSettings($settings);
        } catch (DecryptException) {
            return $this->withoutUnreadableKey();
        } catch (Throwable) {
            return $this->fromConfig();
        }
    }

    private function fromSettings(GA4ReportsSettings $settings): GA4ReportsConfigData
    {
        $settingsRouteSlug = trim($settings->route_slug);

        return new GA4ReportsConfigData(
            enabled: $settings->enabled,
            propertyId: trim($settings->property_id),
            credentialsPath: trim($settings->credentials_path),
            syncDays: max(1, $settings->sync_days),
            routeSlug: $settingsRouteSlug !== '' ? $settingsRouteSlug : 'ga4-reports',
            hasStoredKey: ($settings->service_account_key ?? '') !== '',
        );
    }

    /** The key was saved under another APP_KEY. The other settings are still good, and the owner is told about the key. */
    private function withoutUnreadableKey(): GA4ReportsConfigData
    {
        $saved = resolve(GA4ReportsSettings::class)->getRepository()->getPropertiesInGroup(GA4ReportsSettings::group());

        return new GA4ReportsConfigData(
            enabled: ($saved['enabled'] ?? false) === true,
            propertyId: $this->text($saved['property_id'] ?? null),
            credentialsPath: $this->text($saved['credentials_path'] ?? null),
            syncDays: $this->days($saved['sync_days'] ?? null),
            routeSlug: $this->text($saved['route_slug'] ?? null) ?: 'ga4-reports',
            isKeyUnreadable: true,
        );
    }

    private function fromConfig(): GA4ReportsConfigData
    {
        return new GA4ReportsConfigData(
            enabled: config('capell-ga4-reports.enabled', false) === true,
            propertyId: $this->text(config('capell-ga4-reports.property_id')),
            credentialsPath: $this->text(config('capell-ga4-reports.credentials_path')),
            syncDays: $this->days(config('capell-ga4-reports.sync_days')),
            routeSlug: $this->text(config('capell-ga4-reports.route_slug')) ?: 'ga4-reports',
        );
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function days(mixed $value): int
    {
        return is_int($value) ? max(1, $value) : 30;
    }
}
