<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Support\Insights;

/** A client that stops at a number of rows says so, because the rows it left out must not be deleted here. */
interface TellsWhenPageMetricsWereCut
{
    /** Whether the last pageMetrics() left rows of the period out. */
    public function pageMetricsWereCut(): bool;
}
