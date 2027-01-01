# GA4 Reports

<!-- prettier-ignore-start -->

Your Capell admin gets a Google Analytics page with overview figures, a traffic trend and a table of your most-viewed pages. You can answer a colleague without opening another site. It reads from a Google Analytics 4 property that already collects data from your site.

It also needs a key file for a Google service account with read access. The settings say where in Google to get it, and you choose the file or paste its text there. Refreshing the figures needs background jobs running on your server.

Super Admins see the page and can give other administrators access. The same cards can sit on the main dashboard, and neither shows on your public pages. The overview says how many days of the period have been imported so far.

The figures are a copy of finished days up to yesterday, refreshed overnight by default. A button on the page fetches the latest on request, and a note shows when the last refresh finished and what went wrong if one failed. The overview then gives you page views, sessions and engagement for the last 30 days.

## What it does

GA4 Reports copies aggregate Google Analytics 4 metrics into Capell on a schedule. The admin page and dashboard widgets read these local snapshots rather than calling Google during every page view, so a Google API outage does not remove the last successfully stored report.

## Setup requirements

Run the package and settings migrations, then open **Settings** and choose **GA4 Reports settings**, or select **GA4 Reports settings** on the report page. The screen has three steps:

1. **The key from Google.** In Google Cloud, switch on the Google Analytics Data API, make a service account and create a key of the type JSON for it. Choose that file, or paste all of its text. The browser reads the file into the field; the file itself is never uploaded.
2. **The property.** Enter the numeric GA4 property ID, and give the address of the service account the role Viewer in Google Analytics. Once a key is saved, the screen shows that address.
3. **Check and switch on.** **Check the connection** asks Google for the sessions of yesterday and keeps nothing. If Google refuses, the message says what to do: make a new key, give access, switch on the API or correct the property ID.

Capell keeps two values of the file, the address and the private key, encrypted with the application's `APP_KEY`. The screen, the settings export, the activity log and stored errors never show the private key. If `APP_KEY` changes, the key can no longer be read and the screen asks for it again; the other settings stay.

A site whose developer keeps the key file on the server can still enter its path under **Advanced**. A key entered on the screen is used before that file.

Laravel's scheduler must be running. The default cron expression is `0 2 * * *`, which starts a daily sync at 02:00 in the application's scheduler timezone. The package also schedules daily pruning of old sync-run history. These tasks run as scheduled commands rather than queued jobs.

## Where it appears and who can use it

Open **Reports > GA4 Reports** for overview totals, traffic trend, top pages, setup status, last sync, and **Sync now**. Traffic, top-pages, and setup-status widgets can also be enabled on the main dashboard. The **Marketing** workspace links to GA4 Reports under **Performance**.

`View:GA4ReportsPage` controls access to the report page. That page permission also exposes **Sync now**, so grant it only to administrators who may make an immediate Google API request. **GA4 Reports settings** opens for people who may manage extensions.

## Sync lifecycle and recovery

Each sync fetches the configured date window, upserts daily and page-level snapshots for the property, records row counts and status, then clears the report cache. A property-and-window lock prevents overlapping manual or scheduled runs. The scheduled task also uses single-server and overlap protection, which matters on multi-server installations.

The Google client uses a bounded timeout and retries transient HTTP failures; the defaults are three attempts with increasing delay. If the run still fails, Capell stores a redacted error and leaves existing snapshots available. It does not continually retry a failed run in the background. Check the setup-status and last-error display, correct the property access, key, scheduler, or Google API failure, then select **Sync now** or wait for the next scheduled run. An **already running** message means another sync still holds the lock; do not start parallel runs.

## Data visibility, privacy, and retention

Capell stores the GA4 property ID and aggregate metrics by date, including users, sessions, views, engagement, events, key events, average session duration, and page paths and titles. It does not import visitor identifiers or raw GA4 events. Anyone who can view the report can see page-level analytics, so treat that permission as analytics-data access.

Sync history includes its window, status, row counts, timestamps, and a sanitised failure message. A key entered in the settings is stored encrypted, a key file on the server stays where it is, and known secret values are removed from stored errors. Sync-run history is pruned after 90 days by default when the scheduler runs. That retention job does not delete the stored daily or page metric snapshots.

---

For how to use GA4 Reports, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
