<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Exceptions;

use Capell\GA4Reports\Enums\GA4ReportsProblem;
use RuntimeException;

class GA4ReportsApiException extends RuntimeException
{
    public function __construct(string $message = '', public readonly ?GA4ReportsProblem $problem = null)
    {
        parent::__construct($message);
    }
}
