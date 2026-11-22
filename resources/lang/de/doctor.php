<?php

declare(strict_types=1);

return [
    'api_label' => 'GA4-Berichte: API erreichbar',
    'api_disabled' => 'GA4-Berichte ist deaktiviert; die Erreichbarkeit der API ist nicht relevant.',
    'api_unverified' => 'Die Erreichbarkeit der API wurde nicht geprüft. Es wurde weder eine API-Anfrage gestellt noch in den Token-Cache geschrieben.',
    'api_probe' => 'Führen Sie capell:ga4-reports-doctor --probe-api aus, um GA4 zu kontaktieren und das Caching des OAuth-Tokens zu erlauben. Dadurch werden keine Snapshots synchronisiert.',
];
