<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Data;

use Spatie\LaravelData\Data;

/** The saved connection. It says whether there is a key and never holds it, so it can be shown and logged. */
final class GA4ReportsConfigData extends Data
{
    public function __construct(
        public readonly bool $enabled,
        public readonly string $propertyId,
        public readonly string $credentialsPath,
        public readonly int $syncDays,
        public readonly string $routeSlug,
        public readonly bool $hasStoredKey = false,
        public readonly bool $isKeyUnreadable = false,
    ) {}

    public function hasKey(): bool
    {
        return $this->hasStoredKey || $this->credentialsPath !== '';
    }

    public function isConnected(): bool
    {
        return $this->enabled && $this->propertyId !== '' && $this->hasKey();
    }
}
