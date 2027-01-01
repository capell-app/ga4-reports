<?php

declare(strict_types=1);

namespace Capell\GA4Reports\Support\Insights;

use Capell\GA4Reports\Enums\GA4ReportsProblem;
use Capell\GA4Reports\Exceptions\GA4ReportsApiException;
use SensitiveParameter;

/** The key Google gives for a service account. Of the file it comes in, only what a sync needs is kept. */
final readonly class ServiceAccountKey
{
    public const string TOKEN_URI = 'https://oauth2.googleapis.com/token';

    private function __construct(
        /** The address of the service account. It is no secret: the owner adds it to the property in Google Analytics. */
        public string $clientEmail,
        #[SensitiveParameter]
        public string $privateKey,
    ) {}

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['clientEmail' => $this->clientEmail, 'privateKey' => '[redacted]'];
    }

    public static function fromFile(string $path): self
    {
        throw_unless(is_readable($path) && ! is_dir($path), GA4ReportsApiException::class, 'GA4 Reports credentials file is not readable.', GA4ReportsProblem::KeyFileMissing);

        // capell-security-scan: local-stream reads the service-account credentials file at a configured local path
        $contents = file_get_contents($path);

        throw_unless(is_string($contents), GA4ReportsApiException::class, 'GA4 Reports credentials file could not be read.', GA4ReportsProblem::KeyFileMissing);

        return self::parse($contents);
    }

    public static function parse(#[SensitiveParameter] string $contents): self
    {
        $values = self::decode($contents);

        throw_if($values === null, GA4ReportsApiException::class, 'GA4 Reports credentials file contains invalid JSON.', GA4ReportsProblem::KeyUnusable);

        $clientEmail = is_string($values['client_email'] ?? null) ? trim($values['client_email']) : '';
        $privateKey = is_string($values['private_key'] ?? null) ? $values['private_key'] : '';
        $tokenUri = $values['token_uri'] ?? null;

        throw_if($clientEmail === '' || trim($privateKey) === '', GA4ReportsApiException::class, 'GA4 Reports credentials file is missing service account values.', GA4ReportsProblem::KeyUnusable);
        throw_unless(
            $tokenUri === null || (is_string($tokenUri) && trim($tokenUri) === self::TOKEN_URI),
            GA4ReportsApiException::class,
            'GA4 Reports credentials file contains an unsupported service account token endpoint.',
            GA4ReportsProblem::KeyUnusable,
        );

        return new self($clientEmail, $privateKey);
    }

    /** Why this text cannot be the key file, in words that never repeat any of it. Null when it can. */
    public static function problemWith(#[SensitiveParameter] string $contents): ?string
    {
        if (self::decode($contents) === null) {
            return (string) __('capell-ga4-reports::settings.key_not_json');
        }

        try {
            $key = self::parse($contents);
        } catch (GA4ReportsApiException) {
            return (string) __('capell-ga4-reports::settings.key_other_kind');
        }

        return openssl_pkey_get_private($key->privateKey) === false
            ? (string) __('capell-ga4-reports::settings.key_damaged')
            : null;
    }

    public function toStoredText(): string
    {
        return json_encode(['client_email' => $this->clientEmail, 'private_key' => $this->privateKey], JSON_THROW_ON_ERROR);
    }

    /** @return array<array-key, mixed>|null */
    private static function decode(#[SensitiveParameter] string $contents): ?array
    {
        // A file saved on Windows can begin with an invisible mark.
        $values = json_decode(trim(str_replace("\u{FEFF}", '', $contents)), true);

        return is_array($values) ? $values : null;
    }
}
