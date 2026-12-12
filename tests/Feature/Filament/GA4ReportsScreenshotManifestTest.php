<?php

declare(strict_types=1);

use Capell\GA4Reports\Filament\Widgets\GA4ReportsTopPagesTableFilamentWidget;
use Capell\GA4Reports\Tests\GA4ReportsTestCase;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Blade;

uses(GA4ReportsTestCase::class);

it('can scroll the screenshot footer placeholder before waiting for its lazy table', function (): void {
    $html = Blade::render('@livewire($widget, ["lazy" => true])', ['widget' => GA4ReportsTopPagesTableFilamentWidget::class]);
    $source = file_get_contents(dirname(__DIR__, 3) . '/docs/screenshots.json');
    if (! is_string($source)) {
        throw new RuntimeException('The GA4 screenshot manifest is missing.');
    }

    $manifest = json_decode($source, true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($manifest) || ! is_array($entries = $manifest['entries'] ?? null)) {
        throw new RuntimeException('Expected screenshot manifest entries.');
    }

    $entry = collect($entries)->first(static fn (mixed $entry): bool => is_array($entry) && ($entry['id'] ?? null) === 'ga4-reports-top-pages-detail');
    if (! is_array($entry)
        || ! is_array($beforeWait = $entry['beforeWait'] ?? null)
        || ! is_array($interaction = $beforeWait[0] ?? null)
        || ! is_string($selector = $interaction['selector'] ?? null)
        || ! is_string($waitFor = $entry['waitFor'] ?? null)) {
        throw new RuntimeException('Expected a footer scroll selector and table wait selector.');
    }

    $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>' . $html . '</body></html>');
    $placeholders = $document->querySelectorAll($selector);

    expect($html)->toContain('x-intersect')->not->toContain('fi-wi-table')->not->toContain('Top GA4 pages')
        ->and($placeholders->length)->toBe(1)
        ->and($selector)->toBe('[wire\\:snapshot*="g-a4-reports-top-pages-table-filament-widget"]')
        ->and($waitFor)->toBe('.fi-wi-table:has-text("Top GA4 pages") >> nth=1');
});
