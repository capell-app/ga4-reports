<?php

declare(strict_types=1);

return [
    'api_label' => 'GA4 Reports API reachability',
    'api_disabled' => 'GA4 Reports is disabled; API reachability is not applicable.',
    'api_unverified' => 'API reachability has not been verified. No API request or token-cache write was attempted.',
    'api_probe' => 'Run capell:ga4-reports-doctor --probe-api to contact GA4 and allow OAuth token caching. This does not sync snapshots.',
];
