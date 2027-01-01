<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Enums;

use Capell\GA4Reports\Exceptions\GA4ReportsApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Throwable;

/** Why Google Analytics gave no figures, in words an owner can act on. */
enum GA4ReportsProblem: string
{
    case KeyFileMissing = 'key_file_missing';
    case KeyUnusable = 'key_unusable';
    case KeyRefused = 'key_refused';
    case AccessMissing = 'access_missing';
    case ApiSwitchedOff = 'api_switched_off';
    case PropertyUnknown = 'property_unknown';
    case Busy = 'busy';
    case Unreachable = 'unreachable';

    public static function of(Throwable $throwable): ?self
    {
        return match (true) {
            $throwable instanceof GA4ReportsApiException => $throwable->problem,
            $throwable instanceof ConnectionException => self::Unreachable,
            default => null,
        };
    }

    /** A stored message begins with the problem, so that it can be told in the reader's language later. */
    public static function sentenceFor(string $storedMessage): string
    {
        $problem = self::tryFrom(Str::between($storedMessage, '[', ']'));

        return $problem instanceof self ? $problem->sentence() : Str::limit(trim($storedMessage), 180);
    }

    public function sentence(): string
    {
        return (string) __('capell-ga4-reports::problems.' . $this->value);
    }
}
