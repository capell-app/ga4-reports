<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Data\GA4ReportsConfigData;
use Capell\GA4Reports\Data\GA4ReportsCredentialsStatusData;
use Capell\GA4Reports\Exceptions\GA4ReportsApiException;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Capell\GA4Reports\Support\Insights\ServiceAccountKey;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What may be said about the key in use: that it is there, and whose it is. The key itself never leaves this class.
 *
 * @method static GA4ReportsCredentialsStatusData run(GA4ReportsConfigData $config)
 */
final class DescribeGA4ReportsKeyAction
{
    use AsFake;
    use AsObject;

    public function handle(GA4ReportsConfigData $config): GA4ReportsCredentialsStatusData
    {
        if ($config->isKeyUnreadable) {
            return new GA4ReportsCredentialsStatusData(GA4ReportsCredentialsStatusData::STATUS_NOT_READABLE, readable: false, valid: false, messageKey: 'capell-ga4-reports::settings.key_unreadable');
        }

        return $config->hasStoredKey
            ? new GA4ReportsCredentialsStatusData(GA4ReportsCredentialsStatusData::STATUS_VALID, readable: true, valid: true, messageKey: 'capell-ga4-reports::settings.key_saved_short')
            : CheckGA4ReportsCredentialsPathAction::run($config->credentialsPath);
    }

    /** The address the owner gives access to in Google Analytics, or null while no key is saved. */
    public function address(GA4ReportsConfigData $config): ?string
    {
        if (! $config->hasStoredKey) {
            return null;
        }

        try {
            return ServiceAccountKey::parse((string) resolve(GA4ReportsSettings::class)->service_account_key)->clientEmail;
        } catch (GA4ReportsApiException) {
            return null;
        }
    }
}
