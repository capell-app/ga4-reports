<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Exceptions;

final class GA4ReportsMissingAccessTokenException extends GA4ReportsApiException
{
    public static function fromTokenResponse(): self
    {
        return new self('Google returned no GA4 Reports access token. Check the service account credentials, then run the sync again.');
    }
}
