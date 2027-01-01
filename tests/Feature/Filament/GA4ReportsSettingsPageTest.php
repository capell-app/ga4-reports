<?php

declare(strict_types=1);

use Capell\Admin\Actions\Navigation\BuildSettingsHubAction;
use Capell\Admin\Actions\PersistMissingSettingsDefaultsAction;
use Capell\Admin\Support\Extensions\ExtensionManagementSurfaceRegistry;
use Capell\Core\Actions\Settings\ReadSettingsAction;
use Capell\GA4Reports\Actions\ResolveGA4ReportsConfigAction;
use Capell\GA4Reports\Actions\SyncGA4ReportsMetricsAction;
use Capell\GA4Reports\Contracts\GA4ReportsDataClientInterface;
use Capell\GA4Reports\Filament\Pages\GA4ReportsPage;
use Capell\GA4Reports\Filament\Pages\GA4ReportsSettingsPage;
use Capell\GA4Reports\Filament\Widgets\GA4ReportsSetupStatusFilamentWidget;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Capell\GA4Reports\Support\Insights\GA4ReportsDataClient;
use Capell\GA4Reports\Tests\Fakes\FakeGA4ReportsDataClient;
use Capell\GA4Reports\Tests\GA4ReportsAdminTestCase;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(GA4ReportsAdminTestCase::class);

const GA4_KEY_ADDRESS = 'reports@village-hall.iam.gserviceaccount.com';

beforeEach(function (): void {
    Http::preventStrayRequests();
    PersistMissingSettingsDefaultsAction::run(GA4ReportsSettings::class);
});

/** A key made here and now, which no account at Google knows. */
function madeUpGoogleKey(): string
{
    static $key = null;

    if (is_string($key)) {
        return $key;
    }

    $made = openssl_pkey_new(['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    throw_if($made === false, RuntimeException::class, 'OpenSSL made no key.');
    openssl_pkey_export($made, $key);

    return (string) $key;
}

/** @param array<string, mixed> $values */
function googleKeyFile(array $values = []): string
{
    return json_encode([
        'type' => 'service_account',
        'project_id' => 'village-hall',
        'private_key_id' => 'madeupkeyid0123456789',
        'private_key' => madeUpGoogleKey(),
        'client_email' => GA4_KEY_ADDRESS,
        'token_uri' => 'https://oauth2.googleapis.com/token',
        ...$values,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
}

/** A line from the middle of the key, which stays the same however the text around it is written. */
function lineOfGoogleKey(): string
{
    return explode("\n", madeUpGoogleKey())[3];
}

/** Letters and digits from the middle of the key, which look the same in JSON, where a slash is written as \/. */
function partOfGoogleKey(): string
{
    preg_match_all('/[A-Za-z0-9]{12,}/', implode("\n", array_slice(explode("\n", madeUpGoogleKey()), 3, 9)), $found);

    return $found[0][0] ?? throw new RuntimeException('The made up key has no such part.');
}

function saveGoogleConnection(bool $enabled = true): void
{
    $settings = resolve(GA4ReportsSettings::class);
    $settings->enabled = $enabled;
    $settings->property_id = '123456789';
    $settings->service_account_key = googleKeyFile();
    $settings->save();
}

function savedGoogleSetting(string $name): mixed
{
    return resolve(GA4ReportsSettings::class)->refresh()->toArray()[$name] ?? null;
}

function savedGoogleKey(): string
{
    return resolve(GA4ReportsSettings::class)->refresh()->service_account_key ?? '';
}

function madeUpGooglePublicKey(): string
{
    $key = openssl_pkey_get_private(madeUpGoogleKey());
    throw_if($key === false, RuntimeException::class, 'OpenSSL cannot read its own key.');
    $details = openssl_pkey_get_details($key);

    return is_array($details) && is_string($details['key'] ?? null) ? $details['key'] : '';
}

/** Everything the browser is given: the markup, and the state and effects Livewire sends along. */
function sentToBrowserByGoogleSettings(Testable $page): string
{
    return $page->html() . json_encode($page->__get('snapshot'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . json_encode($page->__get('effects'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

function whatTheGoogleCheckSaid(): string
{
    resolve(NotificationMailbox::class)->flush();
    $messages = new Notifications;
    $messages->mount();
    $messages->pullNotifications();

    return html_entity_decode(json_encode($messages->notifications->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES);
}

function checkGoogleConnection(): string
{
    Livewire::test(GA4ReportsSettingsPage::class)->callAction(TestAction::make('checkConnection')->schemaComponent('check'));

    return whatTheGoogleCheckSaid();
}

/** @param array<string, mixed> $answer */
function answerAsGoogle(array $answer = [], int $status = 200): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'made-up-token', 'expires_in' => 3600]),
        'https://analyticsdata.googleapis.com/*' => Http::response($answer, $status),
    ]);
}

it('opens for a person who manages the extensions, from the settings screen and by its address', function (): void {
    $this->actingAsAdmin();

    $this->get(GA4ReportsSettingsPage::getUrl())->assertOk()->assertSee(__('capell-ga4-reports::settings.step_key'));

    expect(collect(BuildSettingsHubAction::run())->flatMap(fn ($group): array => $group->entries)->pluck('url'))->toContain(GA4ReportsSettingsPage::getUrl());
    Livewire::test(GA4ReportsPage::class)->assertActionVisible('settings');
});

it('stays closed for everybody else', function (): void {
    $this->get(GA4ReportsSettingsPage::getUrl())->assertRedirect();
    // Everything about the figures, but not the extensions.
    Permission::query()->firstOrCreate(['name' => 'View:GA4ReportsPage', 'guard_name' => 'web']);
    Role::query()->firstOrCreate(['name' => 'editor', 'guard_name' => 'web'])->givePermissionTo('View:GA4ReportsPage');
    $this->actingAsRole('editor');

    expect($this->get(GA4ReportsSettingsPage::getUrl())->status())->toBeIn([302, 403, 404]);
    Livewire::test(GA4ReportsSettingsPage::class)->assertForbidden();
});

it('stores the key file encrypted, takes it out of the page, and fetches with it', function (): void {
    $this->actingAsAdmin();

    $page = Livewire::test(GA4ReportsSettingsPage::class)
        // A file saved on Windows begins with an invisible mark.
        ->fillForm(['service_account_key' => "\u{FEFF}" . googleKeyFile() . "\n", 'property_id' => ' 123456789 ', 'enabled' => true])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.service_account_key', null)
        ->assertSee(GA4_KEY_ADDRESS);

    expect(sentToBrowserByGoogleSettings($page))->not->toContain(partOfGoogleKey())
        ->and(DB::table('settings')->where('group', 'ga4_reports')->pluck('payload')->implode(''))->not->toContain(partOfGoogleKey())->not->toContain(GA4_KEY_ADDRESS)
        // Of the file, only what a sync needs is kept.
        ->and(array_keys((array) json_decode(savedGoogleKey(), true)))->toBe(['client_email', 'private_key']);

    app()->forgetScopedInstances();
    answerAsGoogle(['rows' => []]);
    SyncGA4ReportsMetricsAction::run();

    expect(GA4ReportsSyncRun::query()->sole()->status)->toBe('succeeded');
    Http::assertSent(static function (Request $request): bool {
        $assertion = $request->data()['assertion'] ?? null;

        if (! is_string($assertion)) {
            return false;
        }

        [$head, $claims, $signature] = explode('.', $assertion);
        $decode = static fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'), true);

        return str_contains($decode($claims), GA4_KEY_ADDRESS) && openssl_verify($head . '.' . $claims, $decode($signature), madeUpGooglePublicKey(), OPENSSL_ALGO_SHA256) === 1;
    });
});

it('never gives the saved key back to a screen, an export, the activity log or a log file', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, static function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message . print_r($message->context, true);
    });
    $this->actingAsAdmin();
    Livewire::test(GA4ReportsSettingsPage::class)
        ->fillForm(['service_account_key' => googleKeyFile(), 'property_id' => '123456789', 'enabled' => true])
        ->call('save')
        ->assertHasNoFormErrors();
    app()->forgetInstance(GA4ReportsSettings::class);

    // A sync that fails with words that repeat the key, also broken over lines in another way.
    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(
        configured: true,
        shouldFail: true,
        failureMessage: 'Could not sign for ' . GA4_KEY_ADDRESS . ' with ' . str_replace("\n", '\n', madeUpGoogleKey()),
    ));
    SyncGA4ReportsMetricsAction::run();

    $places = [
        'settings page' => (string) $this->get(GA4ReportsSettingsPage::getUrl())->assertOk()->getContent(),
        'settings page state' => sentToBrowserByGoogleSettings(Livewire::test(GA4ReportsSettingsPage::class)),
        'setup status' => sentToBrowserByGoogleSettings(Livewire::test(GA4ReportsSetupStatusFilamentWidget::class)),
        'stored error' => (string) GA4ReportsSyncRun::query()->sole()->error_message,
        'settings export' => json_encode(ReadSettingsAction::run('ga4_reports'), JSON_THROW_ON_ERROR),
        'activity' => DB::table('activity_log')->get()->toJson(),
        'log' => implode("\n", $logged),
        'dump of the client' => print_r(GA4ReportsDataClient::fromSettings(ResolveGA4ReportsConfigAction::run()), true),
    ];

    foreach ($places as $place => $text) {
        expect(str_contains($text, partOfGoogleKey()))->toBeFalse($place);
    }

    expect($places['stored error'])->not->toContain(GA4_KEY_ADDRESS)
        // That somebody changed the key is noted, only not which one it is.
        ->and($places['activity'])->toContain('ga4_reports.service_account_key');
});

it('keeps the saved key when the field stays empty, and replaces or removes it when asked', function (): void {
    saveGoogleConnection();
    $this->actingAsAdmin();

    Livewire::test(GA4ReportsSettingsPage::class)->fillForm(['sync_days' => 14])->call('save')->assertHasNoFormErrors();
    expect(savedGoogleSetting('sync_days'))->toBe(14)
        ->and(savedGoogleKey())->toContain(GA4_KEY_ADDRESS);

    $page = Livewire::test(GA4ReportsSettingsPage::class)
        ->fillForm(['service_account_key' => googleKeyFile(['client_email' => 'second@village-hall.iam.gserviceaccount.com'])])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(savedGoogleKey())->toContain('second@village-hall');

    $page->callAction(TestAction::make('removeKey')->schemaComponent('service_account_key'))->assertHasNoFormErrors();
    expect(savedGoogleSetting('service_account_key'))->toBeNull()
        ->and(savedGoogleSetting('property_id'))->toBe('123456789');
});

it('refuses a file that is not the key, in words that do not repeat it', function (Closure $file, string $reason): void {
    $this->actingAsAdmin();

    $page = Livewire::test(GA4ReportsSettingsPage::class)
        ->fillForm(['service_account_key' => $file()])
        ->call('save')
        ->assertHasFormErrors(['service_account_key']);

    expect((string) $page->errors()->first('data.service_account_key'))->toBe(__('capell-ga4-reports::settings.' . $reason))
        ->and(savedGoogleSetting('service_account_key'))->toBeNull();
})->with([
    'only the private key' => [fn (): string => madeUpGoogleKey(), 'key_not_json'],
    'half of the file' => [fn (): string => substr(googleKeyFile(), 0, 300), 'key_not_json'],
    'the file of a sign-in client' => [fn (): string => '{"installed":{"client_id":"1.apps.googleusercontent.com","client_secret":"made-up"}}', 'key_other_kind'],
    'a file that sends the key elsewhere' => [fn (): string => googleKeyFile(['token_uri' => 'https://example.test/token']), 'key_other_kind'],
    'a key with a part missing' => [fn (): string => googleKeyFile(['private_key' => str_replace(lineOfGoogleKey(), '', madeUpGoogleKey())]), 'key_damaged'],
]);

it('opens, keeps the other settings and takes a new key when the saved one was encrypted under another APP_KEY', function (): void {
    saveGoogleConnection();
    $otherKey = new Encrypter(str_repeat('k', 32), 'AES-256-CBC');
    DB::table('settings')->where('group', 'ga4_reports')->where('name', 'service_account_key')
        ->update(['payload' => json_encode($otherKey->encrypt(googleKeyFile()), JSON_THROW_ON_ERROR)]);
    app()->forgetInstance(GA4ReportsSettings::class);
    $this->actingAsAdmin();

    expect(GA4ReportsSettingsPage::isConfigured())->toBeFalse();
    Livewire::test(GA4ReportsSetupStatusFilamentWidget::class)->assertSee(__('capell-ga4-reports::settings.key_unreadable'))->assertSee('123456789');

    Livewire::test(GA4ReportsSettingsPage::class)
        ->assertSee(__('capell-ga4-reports::settings.key_unreadable'))
        ->assertSet('data.property_id', '123456789')
        ->fillForm(['service_account_key' => googleKeyFile()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(savedGoogleKey())->toContain(GA4_KEY_ADDRESS)
        ->and(savedGoogleSetting('property_id'))->toBe('123456789');
});

it('goes on with a key file on the server, and prefers the key that was entered', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'ga4-key');
    file_put_contents($path, googleKeyFile(['client_email' => 'on-the-server@village-hall.iam.gserviceaccount.com']));
    $this->actingAsAdmin();
    answerAsGoogle(['rows' => []]);
    $askedFor = static fn (string $address): Closure => static fn (Request $request): bool => str_contains((string) base64_decode(strtr(explode('.', (string) ($request->data()['assertion'] ?? '..'))[1] ?? '', '-_', '+/')), $address);

    try {
        $page = Livewire::test(GA4ReportsSettingsPage::class)
            ->fillForm(['property_id' => '123456789', 'credentials_path' => $path])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSee(__('capell-ga4-reports::settings.key_on_server'));

        checkGoogleConnection();
        Http::assertSent($askedFor('on-the-server@village-hall'));

        $page->fillForm(['service_account_key' => googleKeyFile()])->call('save')->assertHasNoFormErrors();
        checkGoogleConnection();
        Http::assertSent($askedFor(GA4_KEY_ADDRESS));
    } finally {
        unlink($path);
    }
});

it('checks the connection before the reports are on, and says what Google answered', function (): void {
    saveGoogleConnection(enabled: false);
    $this->actingAsAdmin();
    answerAsGoogle(['rows' => [['dimensionValues' => [['value' => now()->subDay()->format('Ymd')]], 'metricValues' => [['value' => '900'], ['value' => '1234'], ['value' => '3000']]]]]);

    $said = checkGoogleConnection();

    expect($said)->toContain((string) __('capell-ga4-reports::settings.check.sessions', ['count' => '1,234']))
        ->toContain((string) __('capell-ga4-reports::settings.check.switch_on'))
        ->toContain('"status":"success"')
        ->and(GA4ReportsSyncRun::query()->count())->toBe(0);

    // The second check asks Google again, and does not lean on the token of the first.
    checkGoogleConnection();
    Http::assertSentCount(4);
});

it('says what to do when Google gives no figures, and nothing of what Google repeated', function (Closure $google, string $problem): void {
    saveGoogleConnection();
    $this->actingAsAdmin();
    $google();

    $said = checkGoogleConnection();

    expect($said)->toContain((string) __('capell-ga4-reports::problems.' . $problem))
        ->not->toContain('repeated words')
        ->not->toContain('"status":"success"');
})->with([
    'a deleted key' => [fn () => Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'repeated words'], 400)]), 'key_refused'],
    'a property the key may not read' => [fn () => answerAsGoogle(['error' => ['status' => 'PERMISSION_DENIED', 'message' => 'repeated words']], 403), 'access_missing'],
    'the Data API switched off' => [fn () => answerAsGoogle(['error' => ['status' => 'PERMISSION_DENIED', 'details' => [['reason' => 'SERVICE_DISABLED']]]], 403), 'api_switched_off'],
    'a property ID Google does not take' => [fn () => answerAsGoogle(['error' => ['status' => 'INVALID_ARGUMENT']], 400), 'property_unknown'],
    'too many questions' => [fn () => answerAsGoogle(['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429), 'busy'],
    'Google out of order' => [fn () => answerAsGoogle([], 503), 'unreachable'],
    'no way to Google' => [fn () => Http::fake(static fn () => throw new ConnectionException('repeated words')), 'unreachable'],
]);

it('checks only what is saved, and says when something is missing', function (): void {
    $this->actingAsAdmin();
    Http::fake();

    expect(checkGoogleConnection())->toContain((string) __('capell-ga4-reports::settings.check.incomplete_body'));

    Livewire::test(GA4ReportsSettingsPage::class)
        ->fillForm(['service_account_key' => googleKeyFile()])
        ->callAction(TestAction::make('checkConnection')->schemaComponent('check'));

    expect(whatTheGoogleCheckSaid())->toContain((string) __('capell-ga4-reports::settings.check.save_first_body'));
    Http::assertNothingSent();
});

it('tells a failed sync in the language of the reader', function (): void {
    saveGoogleConnection();
    $this->actingAsAdmin();
    config()->set('capell-ga4-reports.http_retry_times', 1);
    answerAsGoogle(['error' => ['status' => 'PERMISSION_DENIED']], 403);
    SyncGA4ReportsMetricsAction::run();

    app()->setLocale('de');

    Livewire::test(GA4ReportsSetupStatusFilamentWidget::class)
        ->assertSee(__('capell-ga4-reports::problems.access_missing', locale: 'de'))
        ->assertSee(__('capell-ga4-reports::widgets.status_failed', locale: 'de'))
        ->assertDontSee('HTTP status');
});

it('has one screen for its settings, and no second form in the list of extensions', function (): void {
    expect(resolve(ExtensionManagementSurfaceRegistry::class)->surfacesForPackage('capell-app/ga4-reports'))->toBe([]);
});
