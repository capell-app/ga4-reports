<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Filament\Settings;

use Capell\Admin\Filament\Contracts\HasSchema;
use Capell\Admin\Filament\Settings\AdvancedSettingsSection;
use Capell\Admin\Filament\Support\HelperText;
use Capell\GA4Reports\Actions\CheckGA4ReportsCredentialsPathAction;
use Capell\GA4Reports\Actions\DescribeGA4ReportsKeyAction;
use Capell\GA4Reports\Actions\ResolveGA4ReportsConfigAction;
use Capell\GA4Reports\Filament\Pages\GA4ReportsSettingsPage;
use Capell\GA4Reports\Support\Insights\ServiceAccountKey;
use Closure;
use Cron\CronExpression;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Override;

final class GA4ReportsSettingsSchema implements HasSchema
{
    private const string GOOGLE_ACCOUNTS = 'https://console.cloud.google.com/iam-admin/serviceaccounts';

    private const string GOOGLE_API = 'https://console.cloud.google.com/apis/library/analyticsdata.googleapis.com';

    private const string GOOGLE_ANALYTICS = 'https://analytics.google.com/analytics/web/';

    private const string KEY_FIELD = 'ga4-reports-key';

    /** A key file has about 2,400 characters. */
    private const int LONGEST_KEY = 20000;

    /** @return list<Component> */
    #[Override]
    public static function make(Schema $configurator): array
    {
        return [
            Section::make(__('capell-ga4-reports::settings.step_key'))
                ->description(__('capell-ga4-reports::settings.step_key_help'))
                ->columnSpanFull()
                ->schema([
                    Actions::make([
                        self::link('open_google_api', self::GOOGLE_API),
                        self::link('open_google_accounts', self::GOOGLE_ACCOUNTS),
                    ]),
                    self::key(),
                    Actions::make([self::chooseFile()])->key('choose_file', isInheritable: false),
                ]),
            Section::make(__('capell-ga4-reports::settings.step_property'))
                ->description(static fn (): string => self::propertyHelp())
                ->columnSpanFull()
                ->schema([
                    Actions::make([self::link('open_google_analytics', self::GOOGLE_ANALYTICS)]),
                    TextInput::make('property_id')
                        ->label(__('capell-ga4-reports::settings.property_id'))
                        ->helperText(__('capell-ga4-reports::settings.property_id_helper'))
                        ->trim()
                        ->regex('/^\d+$/')
                        ->validationMessages(['regex' => __('capell-ga4-reports::settings.property_id_invalid')]),
                ]),
            Section::make(__('capell-ga4-reports::settings.step_check'))
                ->description(__('capell-ga4-reports::settings.step_check_help'))
                ->columnSpanFull()
                ->schema([
                    Actions::make([
                        Action::make('checkConnection')
                            ->label(__('capell-ga4-reports::settings.check.label'))
                            ->icon(Heroicon::OutlinedSignal)
                            ->color('gray')
                            ->action(static fn (GA4ReportsSettingsPage $livewire) => $livewire->checkConnection()),
                    ])->key('check', isInheritable: false),
                    HelperText::apply(
                        Toggle::make('enabled')
                            ->label(__('capell-ga4-reports::settings.enabled')),
                        'capell-ga4-reports::settings.enabled_helper',
                    ),
                ]),
            AdvancedSettingsSection::make([
                TextInput::make('sync_days')
                    ->label(__('capell-ga4-reports::settings.sync_days'))
                    ->helperText(__('capell-ga4-reports::settings.sync_days_helper'))
                    ->required()
                    ->integer()
                    ->minValue(1)
                    ->suffix(__('capell-admin::form.days')),
                TextInput::make('sync_cron')
                    ->label(__('capell-ga4-reports::settings.sync_cron'))
                    ->helperText(__('capell-ga4-reports::settings.sync_cron_helper'))
                    ->required()
                    ->rules([self::syncCronRule(...)]),
                TextInput::make('credentials_path')
                    ->label(__('capell-ga4-reports::settings.credentials_path'))
                    ->helperText(__('capell-ga4-reports::settings.credentials_path_helper'))
                    ->maxLength(1024)
                    // Wrapped: Filament calls a closure it is handed, and only then has the rule itself.
                    ->rules([self::credentialsPathRule(...)]),
            ]),
        ];
    }

    /** Always empty when the page opens: the line below it says what is saved. */
    private static function key(): Textarea
    {
        return Textarea::make('service_account_key')
            ->id(self::KEY_FIELD)
            ->label(__('capell-ga4-reports::settings.service_account_key'))
            ->placeholder('{ "type": "service_account", … }')
            ->rows(4)
            ->maxLength(self::LONGEST_KEY)
            // A browser may send what it checks the spelling of to its maker.
            ->extraInputAttributes(['spellcheck' => 'false', 'autocomplete' => 'off', 'autocapitalize' => 'off', 'class' => 'font-mono'])
            ->helperText(static fn (): string => self::savedKey())
            // An empty field leaves the saved key alone.
            ->dehydrated(static fn (mixed $state): bool => filled($state))
            ->rules([static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                $problem = is_string($value) && trim($value) !== '' ? ServiceAccountKey::problemWith($value) : null;

                if ($problem !== null) {
                    $fail($problem);
                }
            }])
            ->hintAction(
                Action::make('removeKey')
                    ->label(__('capell-ga4-reports::settings.key_remove'))
                    // On a phone only the icon shows; its label stays there for screen readers. Only a button can do that.
                    ->button()
                    ->outlined()
                    ->size(Size::Small)
                    ->labeledFrom('md')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('capell-ga4-reports::settings.key_remove_heading'))
                    ->modalDescription(__('capell-ga4-reports::settings.key_remove_description'))
                    ->visible(static function (): bool {
                        $config = ResolveGA4ReportsConfigAction::run();

                        return $config->hasStoredKey || $config->isKeyUnreadable;
                    })
                    ->action(static fn (GA4ReportsSettingsPage $livewire) => $livewire->removeKey()),
            );
    }

    /** The browser reads the file into the field. An upload would leave a readable copy of the key on the server. */
    private static function chooseFile(): Action
    {
        $field = Js::from(self::KEY_FIELD);
        $longest = self::LONGEST_KEY;
        $tooLong = Js::from(__('capell-ga4-reports::settings.key_not_json'));

        return Action::make('chooseKeyFile')
            ->label(__('capell-ga4-reports::settings.key_choose_file'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->alpineClickHandler(<<<JS
                const picker = Object.assign(document.createElement('input'), { type: 'file', accept: '.json,application/json', hidden: true });
                picker.addEventListener('change', async () => {
                    const file = picker.files[0];
                    picker.remove();
                    if (! file) return;
                    if (file.size > {$longest}) { \$tooltip({$tooLong}, { theme: \$store.theme, timeout: 6000 }); return; }
                    const field = document.getElementById({$field});
                    field.value = await file.text();
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                    field.focus();
                });
                document.body.append(picker);
                picker.click();
                JS);
    }

    private static function link(string $name, string $url): Action
    {
        return Action::make($name)
            ->label(__('capell-ga4-reports::settings.' . $name))
            ->icon(Heroicon::ArrowTopRightOnSquare)
            ->link()
            ->url($url, shouldOpenInNewTab: true);
    }

    private static function savedKey(): string
    {
        $config = ResolveGA4ReportsConfigAction::run();
        $address = DescribeGA4ReportsKeyAction::make()->address($config);

        return match (true) {
            $address !== null => (string) __('capell-ga4-reports::settings.key_saved', ['address' => $address]),
            $config->isKeyUnreadable => (string) __('capell-ga4-reports::settings.key_unreadable'),
            $config->credentialsPath !== '' => (string) __('capell-ga4-reports::settings.key_on_server'),
            default => (string) __('capell-ga4-reports::settings.key_not_saved'),
        };
    }

    private static function propertyHelp(): string
    {
        $address = DescribeGA4ReportsKeyAction::make()->address(ResolveGA4ReportsConfigAction::run());

        return $address === null
            ? (string) __('capell-ga4-reports::settings.step_property_help')
            : (string) __('capell-ga4-reports::settings.step_property_help_address', ['address' => $address]);
    }

    /** One wrong word here would stop every scheduled task of the site, not only this one. */
    private static function syncCronRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! CronExpression::isValidExpression(trim($value))) {
                $fail((string) __('capell-ga4-reports::settings.sync_cron_invalid'));
            }
        };
    }

    private static function credentialsPathRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null) {
                return;
            }

            if (! is_string($value) && ! is_numeric($value)) {
                $fail((string) __('capell-ga4-reports::settings.credentials_path_not_readable'));

                return;
            }

            $path = trim((string) $value);

            if ($path === '') {
                return;
            }

            $status = CheckGA4ReportsCredentialsPathAction::run($path);

            if (! $status->valid) {
                $fail((string) __($status->messageKey));
            }
        };
    }
}
