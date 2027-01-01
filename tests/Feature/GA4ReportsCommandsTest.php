<?php

declare(strict_types=1);

use Capell\GA4Reports\Actions\CheckGA4ReportsCredentialsPathAction;
use Capell\GA4Reports\Contracts\GA4ReportsDataClientInterface;
use Capell\GA4Reports\Data\GA4ReportsCredentialsStatusData;
use Capell\GA4Reports\Filament\Pages\GA4ReportsPage;
use Capell\GA4Reports\Models\GA4ReportsSyncRun;
use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Capell\GA4Reports\Tests\Fakes\FakeGA4ReportsDataClient;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

uses(GA4ReportsTestCase::class, CreatesAdminUser::class);

it('tells the operator the sync did nothing when GA4 is not configured', function (): void {
    app()->instance(GA4ReportsDataClientInterface::class, new FakeGA4ReportsDataClient(configured: false));

    $this->artisan('capell:ga4-reports-sync')
        ->expectsOutput('GA4 Reports is not configured.')
        ->assertSuccessful();
});

it('prunes expired sync runs from the console and reports the count', function (): void {
    GA4ReportsSyncRun::query()->create([
        'property_id' => 'properties/123',
        'status' => 'completed',
        'window_start' => now()->subDays(400)->toDateString(),
        'window_end' => now()->subDays(371)->toDateString(),
        'started_at' => now()->subDays(371),
        'finished_at' => now()->subDays(371),
    ]);

    $this->artisan('capell:ga4-reports-prune')->assertSuccessful();

    expect(GA4ReportsSyncRun::query()->count())->toBe(0);
});

it('classifies credentials paths without ever returning the file contents', function (string $contents, string $status, bool $valid): void {
    $path = tempnam(sys_get_temp_dir(), 'ga4-credentials');
    file_put_contents($path, $contents);

    try {
        $result = CheckGA4ReportsCredentialsPathAction::run($path);
    } finally {
        unlink($path);
    }

    expect($result->status)->toBe($status)
        ->and($result->valid)->toBe($valid)
        ->and($result->readable)->toBeTrue()
        ->and(json_encode($result->toArray()))->not->toContain('PRIVATE');
})->with([
    'invalid JSON' => ['not json', GA4ReportsCredentialsStatusData::STATUS_INVALID_JSON, false],
    'JSON that is not an object' => ['"text"', GA4ReportsCredentialsStatusData::STATUS_INVALID_JSON, false],
    'missing service-account keys' => ['{"client_email":"a@example.test"}', GA4ReportsCredentialsStatusData::STATUS_INVALID_SERVICE_ACCOUNT, false],
    'blank private key' => ['{"client_email":"a@example.test","private_key":" "}', GA4ReportsCredentialsStatusData::STATUS_INVALID_SERVICE_ACCOUNT, false],
    'valid service account' => ['{"client_email":"a@example.test","private_key":"PRIVATE"}', GA4ReportsCredentialsStatusData::STATUS_VALID, true],
]);

it('queues a sync from the dashboard page and tells the operator', function (): void {
    Queue::fake();
    $panel = Panel::make()->id('admin')->path('admin')->default();
    Filament::registerPanel($panel);
    Filament::setCurrentPanel($panel);
    Filament::bootCurrentPanel();
    Filament::setServingStatus();
    Route::get('/admin/ga4-reports', static fn (): string => '')->name('filament.admin.pages.ga4-reports');
    $this->actingAsAdmin();

    $settings = new GA4ReportsSettings;
    $settings->enabled = true;
    $settings->property_id = '123456789';
    app()->instance(GA4ReportsSettings::class, $settings);

    // Without a key file the job would stop unseen, so nothing is promised.
    Livewire::test(GA4ReportsPage::class)
        ->callAction('syncNow')
        ->assertNotified((string) __('capell-ga4-reports::sync.not_configured'));
    Queue::assertNothingPushed();

    $settings->credentials_path = '/srv/keys/ga4.json';

    Livewire::test(GA4ReportsPage::class)
        ->callAction('syncNow')
        ->assertNotified((string) __('capell-ga4-reports::sync.queued'));
});

it('reports blank, missing and directory credentials paths as not usable', function (): void {
    expect(CheckGA4ReportsCredentialsPathAction::run('  ')->status)->toBe(GA4ReportsCredentialsStatusData::STATUS_MISSING)
        ->and(CheckGA4ReportsCredentialsPathAction::run('/no/such/credentials.json')->status)->toBe(GA4ReportsCredentialsStatusData::STATUS_NOT_READABLE)
        ->and(CheckGA4ReportsCredentialsPathAction::run(sys_get_temp_dir())->readable)->toBeFalse();
});
