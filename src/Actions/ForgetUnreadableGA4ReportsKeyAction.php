<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Takes a key out that was saved under another APP_KEY. While it is there, none of these settings can be read or saved,
 * so an owner could not enter a new one.
 *
 * @method static void run()
 */
final class ForgetUnreadableGA4ReportsKeyAction
{
    use AsFake;
    use AsObject;

    public function handle(): void
    {
        if (ResolveGA4ReportsConfigAction::run()->isKeyUnreadable) {
            resolve(GA4ReportsSettings::class)->getRepository()->updatePropertiesPayload(GA4ReportsSettings::group(), ['service_account_key' => null]);
        }
    }
}
