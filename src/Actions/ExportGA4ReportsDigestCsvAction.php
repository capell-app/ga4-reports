<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Data\GA4ReportsDigestData;
use Capell\GA4Reports\Data\GA4ReportsTopPageData;
use Capell\GA4Reports\Data\GA4ReportsTrendPointData;
use Capell\GA4Reports\Data\GA4ReportsWindowData;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

/**
 * @method static string run(?GA4ReportsWindowData $window = null, int $topPageLimit = 10)
 */
final class ExportGA4ReportsDigestCsvAction
{
    use AsFake;
    use AsObject;

    public function handle(?GA4ReportsWindowData $window = null, int $topPageLimit = 10): string
    {
        $digest = BuildGA4ReportsDigestAction::run($window, $topPageLimit);

        $rows = [[
            'section',
            'label',
            'value',
            'sessions',
            'total_users',
            'conversions',
            'extra',
        ]];

        if ($digest instanceof GA4ReportsDigestData) {
            $rows = [
                ...$rows,
                ...$this->overviewRows($digest),
                ...$this->trendRows($digest),
                ...$this->topPageRows($digest),
            ];
        }

        return $this->toCsv($rows);
    }

    private function csvValue(string|int|float|bool|null $value): string|int|float|bool|null
    {
        // Encode only at the spreadsheet boundary; retain scalar numbers and storage values.
        return is_string($value) && preg_match('/^(?:[\x00-\x20]*[=+\-@]|[\x00-\x1f])/', $value) === 1
            ? "'" . $value
            : $value;
    }

    /**
     * @return list<list<string>>
     */
    private function overviewRows(GA4ReportsDigestData $digest): array
    {
        return [
            ['overview', 'availability', $digest->overview->availability, '', '', '', ''],
            ['overview', 'observed_days', (string) $digest->overview->observedDays, '', '', '', ''],
            ['overview', 'expected_days', (string) $digest->overview->expectedDays, '', '', '', ''],
            ['overview', 'total_users', $digest->overview->hasObservations() ? (string) $digest->overview->totalUsers : '', '', '', '', ''],
            ['overview', 'sessions', $digest->overview->hasObservations() ? (string) $digest->overview->sessions : '', '', '', '', ''],
            ['overview', 'screen_page_views', $digest->overview->hasObservations() ? (string) $digest->overview->screenPageViews : '', '', '', '', ''],
            ['overview', 'conversions', $digest->overview->hasObservations() ? (string) $digest->overview->conversions : '', '', '', '', ''],
            ['overview', 'event_count', $digest->overview->hasObservations() ? (string) $digest->overview->eventCount : '', '', '', '', ''],
            ['overview', 'engagement_rate', $digest->overview->hasObservations() ? (string) $digest->overview->engagementRate : '', '', '', '', ''],
            ['overview', 'average_session_duration', $digest->overview->hasObservations() ? (string) $digest->overview->averageSessionDuration : '', '', '', '', ''],
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function trendRows(GA4ReportsDigestData $digest): array
    {
        return array_map(
            static fn (GA4ReportsTrendPointData $point): array => [
                'trend',
                $point->label,
                (string) $point->screenPageViews,
                (string) $point->sessions,
                (string) $point->totalUsers,
                '',
                '',
            ],
            $digest->trend,
        );
    }

    /**
     * @return list<list<string>>
     */
    private function topPageRows(GA4ReportsDigestData $digest): array
    {
        return array_map(
            static fn (GA4ReportsTopPageData $page): array => [
                'top_page',
                $page->pagePath,
                (string) $page->screenPageViews,
                (string) $page->sessions,
                (string) $page->totalUsers,
                (string) $page->conversions,
                $page->pageTitle ?? '',
            ],
            $digest->topPages,
        );
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function toCsv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');

        throw_if($stream === false, RuntimeException::class, 'Unable to open temporary CSV stream.');

        foreach ($rows as $row) {
            fputcsv($stream, array_map($this->csvValue(...), $row), escape: '');
        }

        rewind($stream);

        $csv = stream_get_contents($stream);
        fclose($stream);

        throw_if($csv === false, RuntimeException::class, 'Unable to read temporary CSV stream.');

        return $csv;
    }
}
