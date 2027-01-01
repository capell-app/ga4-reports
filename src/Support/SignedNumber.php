<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Support;

use Illuminate\Support\Number;

/** A change with its sign, and with the decimal mark of the reader's language. */
final class SignedNumber
{
    public static function format(float $change): string
    {
        return ($change < 0 ? '-' : '+') . Number::format(abs($change), precision: 1, locale: app()->getLocale());
    }
}
