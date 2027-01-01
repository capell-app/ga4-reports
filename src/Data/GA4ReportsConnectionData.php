<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Data;

use Capell\GA4Reports\Enums\GA4ReportsProblem;

/** What Google Analytics said to the saved connection. Neither connected nor a problem: something is not entered yet. */
final readonly class GA4ReportsConnectionData
{
    public function __construct(
        public bool $isConnected,
        public ?GA4ReportsProblem $problem = null,
        public int $sessionsYesterday = 0,
    ) {}
}
