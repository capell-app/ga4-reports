# Changelog

All notable changes to `capell-app/ga4-reports` will be documented in this file.

## Unreleased

- A site with very many page views keeps the figures of its quiet pages when Google has more rows than one sync fetches.
- Connect Google Analytics without help from a developer. The settings have a screen of their own: choose the key file from Google or paste its text, enter the property ID, and select **Check the connection**. Google's answer appears as a message that says what to do next.
- The key is stored encrypted and is not shown again. A key file on the server keeps working.
- A page is counted once a day with all its views, also when it had two titles or its address came with tracking words. Before, only the last of them was kept.
- The report page shows the last 30 days, so it has figures on a Monday too. A small site can compare two periods: a day without visits counts as zero.
- The setup status and the numbers follow the language of the reader, and a failed sync says what to do.
- A schedule that is not one is refused when you save it, and one saved earlier no longer affects the other scheduled tasks of the site.
- The address of the report page is always `ga4-reports`. The setting for it is gone.

### 2026-06-04

- Added bounded retry/backoff configuration for GA4 token and Data API calls, including transient connection failures, common upstream error statuses, `Retry-After`, and GA4 quota exhaustion responses.
- Report final GA4 quota failures with a specific quota-exhaustion message instead of a generic HTTP failure.
- Documented the new GA4 HTTP retry configuration and retry behavior.

### 2026-06-03

- Replaced the stub `Ga4ReportsHealthCheck` with real diagnostics that verify the snapshot storage tables exist and the integration is configured (enabled, property ID, and a readable service-account credentials file) without disclosing the property ID or credentials path.
- Bound `NullGA4ReportsDataClient` when GA4 Reports is unconfigured so the data-client binding matches the documented behaviour; the real client is bound only when enabled with a property ID and credentials path.
- Removed the orphan `GA4ReportsSettingsPage` (settings are surfaced through the settings group registry).
- Fixed the stray "GA4 Reports 4" wording across the composer description, README, language file, credits doc, and sync command description.
- Rewrote the marketplace summary and description for clarity and buyer benefit.

- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.
