<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Actions;

use Capell\GA4Reports\Settings\GA4ReportsSettings;
use Illuminate\Support\Facades\File;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use SensitiveParameter;
use Throwable;

final class RedactGA4ReportsSyncErrorMessageAction
{
    use AsFake;
    use AsObject;

    public function handle(Throwable|string $error): string
    {
        $redacted = $error instanceof Throwable ? $error->getMessage() : $error;

        foreach ($this->knownSensitiveValues() as $value) {
            $redacted = str_replace($value, '[redacted]', $redacted);
        }

        foreach ($this->patterns() as $pattern => $replacement) {
            $redacted = preg_replace($pattern, $replacement, $redacted) ?? $redacted;
        }

        return $redacted;
    }

    /**
     * @return list<non-empty-string>
     */
    private function knownSensitiveValues(): array
    {
        $config = ResolveGA4ReportsConfigAction::run();
        $values = [$config->credentialsPath];

        if ($config->hasStoredKey) {
            $values = [...$values, ...$this->credentialValues((string) resolve(GA4ReportsSettings::class)->service_account_key)];
        }

        if ($config->credentialsPath !== '' && File::isFile($config->credentialsPath) && File::isReadable($config->credentialsPath)) {
            $values = [...$values, ...$this->credentialValues(File::get($config->credentialsPath))];
        }

        return array_values(array_unique(array_filter(
            $values,
            static fn (string $value): bool => mb_strlen($value) >= 8,
        )));
    }

    /**
     * @return list<string>
     */
    private function credentialValues(#[SensitiveParameter] string $contents): array
    {
        $credentials = json_decode($contents, true);

        if (! is_array($credentials)) {
            return [];
        }

        $values = [];

        foreach (['client_email', 'private_key', 'private_key_id', 'client_id', 'token_uri'] as $key) {
            $value = $credentials[$key] ?? null;

            if (is_string($value)) {
                $values[] = $value;
            }
        }

        // A message can hold the key broken over lines in another way, so each line of it goes too.
        return [...$values, ...array_map(trim(...), explode("\n", is_string($credentials['private_key'] ?? null) ? $credentials['private_key'] : ''))];
    }

    /**
     * @return array<non-empty-string, non-empty-string>
     */
    private function patterns(): array
    {
        return [
            '/\b(Authorization)(\s*[:=]\s*)(Bearer|Basic)\s+[^\s,;"]+/i' => '$1$2$3 [redacted]',
            '/\b(api[_-]?key|access[_-]?token|refresh[_-]?token|client[_-]?secret|private[_-]?key|private[_-]?key[_-]?id|assertion|secret|token)(\s*["\']?\s*[:=]\s*["\']?)[^"\'\s,;}{]+/i' => '$1$2[redacted]',
        ];
    }
}
