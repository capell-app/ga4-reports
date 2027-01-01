# Using GA4 Reports

This guide is for owners and operators who want to read their Google Analytics numbers inside the admin. Once your analytics account is connected, the figures appear on a single page so you do not have to leave Capell to see how the site is doing. No technical knowledge is needed. Every step uses the labels you see on screen.

## Using GA4 Reports (how-to)

### How to open the reports page

1. In the admin sidebar, open the **Reports** group.
2. Click **GA4 Reports**.
3. The page shows your overview stats, a traffic trend, your top pages, and a setup status panel.

![An administrator reviews GA4 overview stats, traffic trends, top pages, and setup status.](screenshots/ga4-reports-dashboard-page.png)

### How to read the overview numbers

1. Open **Reports > GA4 Reports**.
2. The **GA4 Reports overview** at the top shows headline figures such as **Users**, **Sessions**, **Views**, **Events**, **Engagement rate**, and **Avg. session duration**.
3. The overview reports imported-day coverage. Missing observations display a dash and a setup or sync next step; an imported zero remains zero. **Vs previous** comparisons appear only when every day in both periods has an imported observation. Partial figures are labelled with their coverage.
4. Below the overview, the **GA4 Reports traffic trend** plots visits over time, and **Top GA4 pages** lists your most-visited pages by **Page path** and **Page title**.

### How to check whether analytics is connected

1. Open **Reports > GA4 Reports**.
2. Find the setup status panel. It tells you whether GA4 Reports is **Configured**, shows the state of the **Key**, the **Last status** of the sync, the **Last sync** time, and any **Last error**.
3. If it reports that GA4 Reports is not configured, no numbers will appear until you finish the settings below.

![A site owner distinguishes not-configured and configured GA4 states before enabling sync.](screenshots/ga4-reports-setup-status.png)

### How to connect your Google Analytics

1. Open **Reports > GA4 Reports** and select **GA4 Reports settings**. You also find it in **Settings**.
2. Select **Switch on the Data API** and switch it on in Google Cloud.
3. Select **Service accounts in Google Cloud**. Make a service account, open its Keys tab and create a key of the type JSON. Google gives you a file.
4. Back in Capell, select **Choose the file**, or paste all of the file's text into **Key file**. Enter your **GA4 property ID**, which has digits only, and save.
5. The screen now shows the address of the service account. In Google Analytics, open Admin, then Property access management, and add that address with the role Viewer.
6. Select **Check the connection**. Google's answer, or what to do next, appears as a message.
7. Turn on **Fetch figures from Google Analytics** and save.

The key is stored encrypted and is not shown again. To use another one, enter it and save. **Remove key** takes it out of Capell; delete it in Google Cloud too if nobody should use it any more.

![A site owner enters the key from Google, the property ID and the schedule.](screenshots/ga4-reports-settings.png)

### How to choose how much data and how often it syncs

1. Open **GA4 Reports settings** and open **Advanced**.
2. Set the **Sync window** to control how many days of data the reports cover.
3. Set the **Sync schedule** to the cron expression that controls how often the figures refresh from Google Analytics. The default refreshes once a day in the early morning; ask your developer for help if you do not work with cron schedules.
4. Save the settings.

### How to refresh the numbers now

1. Open **Reports > GA4 Reports**.
2. Click **Sync now**.
3. Wait for the success notification, then check that the **Last sync** time updates in the setup status panel.
4. You do not enter any numbers by hand. They always come from Google Analytics on the schedule you set, and **Sync now** simply fetches the latest early.

## Troubleshooting

| What you see                               | What it means                                                         | What to do                                                                                                     |
| ------------------------------------------ | --------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| No numbers appear on the reports page      | GA4 Reports is not connected yet                                      | Open **GA4 Reports settings**, follow the three steps and turn on **Fetch figures from Google Analytics**      |
| The setup status shows a **Last error**    | The last sync to Google Analytics did not work                        | Read the **Last error** text, which says what to do, then select **Check the connection** in the settings      |
| **Last sync** shows **Never**              | No sync has run since the connection was set up                       | Click **Sync now**, or wait for the next scheduled sync                                                        |
| A message says the sync is already running | A sync started by the schedule or another person is still in progress | Wait for it to finish, then check the **Last sync** time                                                       |
| The numbers look out of date               | The latest scheduled sync has not run yet                             | Click **Sync now** to fetch fresh figures, or check the setup status panel                                     |
| A metric is unfamiliar                     | The figure measures one part of visitor behaviour                     | Note what it measures before acting; for example **Engagement rate** is the share of sessions that were active |

The digest and its CSV export are developer actions, `BuildGA4ReportsDigestAction` and `ExportGA4ReportsDigestCsvAction`. The admin has no button or schedule for them yet. Their CSV includes availability and observed/expected day counts, empty metric cells for missing observations, and `0` for a measured zero.
