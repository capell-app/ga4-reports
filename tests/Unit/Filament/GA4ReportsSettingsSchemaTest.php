<?php

declare(strict_types=1);

use Capell\GA4Reports\Filament\Settings\GA4ReportsSettingsSchema;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Validator;
use Livewire\Component as LivewireComponent;
use PHPUnit\Framework\Assert;

uses(GA4ReportsTestCase::class);

it('adds translated helper text to the sync window setting', function (): void {
    $livewire = new class extends LivewireComponent implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire);
    $schema->components(GA4ReportsSettingsSchema::make($schema));

    $components = array_values(array_filter(
        $schema->getComponents(),
        static fn (mixed $component): bool => $component instanceof Component,
    ));
    $components = flattenGA4ReportsSettingsComponents($components);

    $helperTranslations = [
        'sync_days' => __('capell-ga4-reports::settings.sync_days_helper'),
    ];

    foreach ($helperTranslations as $field => $translation) {
        expect($translation)
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe("capell-ga4-reports::settings.{$field}_helper");

        $component = collect($components)
            ->first(fn (mixed $component): bool => $component instanceof Component
                && method_exists($component, 'getName')
                && $component->getName() === $field);

        Assert::assertInstanceOf(TextInput::class, $component);
        expect(ga4ReportsHelperText($component))->toBe($translation);
    }
});

it('lets an owner save the connection, and refuses an entry that breaks the sync or the schedule of the site', function (array $entry, bool $accepted): void {
    $livewire = new class extends LivewireComponent implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire);
    $schema->components(GA4ReportsSettingsSchema::make($schema));

    $keyFile = tempnam(sys_get_temp_dir(), 'ga4-key');
    file_put_contents($keyFile, '{"client_email":"a@example.test","private_key":"PRIVATE"}');

    $rules = [];
    foreach (flattenGA4ReportsSettingsComponents(array_values(array_filter(
        $schema->getComponents(),
        static fn (mixed $component): bool => $component instanceof Component,
    ))) as $component) {
        if ($component instanceof TextInput) {
            $rules[$component->getName()] = $component->getValidationRules();
        }
    }

    $entries = [
        'property_id' => '123456789',
        'credentials_path' => $keyFile,
        'sync_days' => 30,
        'sync_cron' => '0 2 * * *',
        ...$entry,
    ];

    try {
        expect(Validator::make($entries, $rules)->passes())->toBe($accepted);
    } finally {
        unlink($keyFile);
    }
})->with([
    'a complete connection' => [[], true],
    'a key file that is not there' => [['credentials_path' => '/no/such/key.json'], false],
    'the measurement ID in place of the property ID' => [['property_id' => 'G-AB12CD34'], false],
    'a schedule in words' => [['sync_cron' => 'every night'], false],
]);

function ga4ReportsHelperText(Component $component): string
{
    $belowContent = $component->getChildComponents('below_content');

    Assert::assertCount(1, $belowContent);
    Assert::assertInstanceOf(Text::class, $belowContent[0]);

    $content = $belowContent[0]->getContent();
    Assert::assertIsString($content);

    return $content;
}

/**
 * @param  array<array-key, Component>  $components
 * @return list<Component>
 */
function flattenGA4ReportsSettingsComponents(array $components): array
{
    /** @var list<Component> $flattenedComponents */
    $flattenedComponents = [];

    foreach ($components as $component) {
        $flattenedComponents[] = $component;
        $childComponents = array_values(array_filter(
            $component->getChildComponents(),
            static fn (mixed $childComponent): bool => $childComponent instanceof Component,
        ));

        array_push($flattenedComponents, ...flattenGA4ReportsSettingsComponents($childComponents));
    }

    return $flattenedComponents;
}
