<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Console\Commands;

use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\Core\Data\Diagnostics\DoctorReportData;
use Capell\GA4Reports\Health\Ga4ReportsHealthCheck;
use Illuminate\Console\Command;

final class GA4ReportsDoctorCommand extends Command
{
    protected $signature = 'capell:ga4-reports-doctor
        {--json : Output a machine-readable health report}
        {--probe-api : Contact GA4 and allow OAuth token cache writes without syncing snapshots}';

    protected $description = 'Report GA4 Reports health without syncing metrics; API reachability requires --probe-api.';

    public function handle(): int
    {
        $checks = Ga4ReportsHealthCheck::runDiagnostics(probeApi: (bool) $this->option('probe-api'));
        $failed = $checks->contains(static fn (DoctorCheckResultData $check): bool => ! $check->passed && ($check->evidence['state'] ?? null) !== 'unverified');
        $unverified = $checks->contains(static fn (DoctorCheckResultData $check): bool => ($check->evidence['state'] ?? null) === 'unverified');
        $report = new DoctorReportData(
            status: $failed ? 'failed' : ($unverified ? 'unverified' : 'passed'),
            checks: $checks,
        );

        if ((bool) $this->option('json')) {
            $this->line(json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } else {
            foreach ($checks as $check) {
                $this->line($check->label . ': ' . $check->message);

                if (! $check->passed && $check->remediation !== null) {
                    $this->line($check->remediation);
                }
            }
        }

        return $report->passed() ? self::SUCCESS : self::FAILURE;
    }
}
