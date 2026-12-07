<?php

declare(strict_types=1);

return [
    'credentials_path' => 'Pfad zu den Dienstkonto-Zugangsdaten',
    'credentials_path_helper' => 'Speichern Sie die JSON-Zugangsdaten außerhalb der Einstellungen und geben Sie hier den absoluten Pfad an.',
    'credentials_path_invalid_json' => 'Die Zugangsdatei des Dienstkontos muss gültiges JSON enthalten.',
    'credentials_path_missing' => 'Nicht festgelegt',
    'credentials_path_not_readable' => 'Die Zugangsdatei des Dienstkontos muss vorhanden und für die Anwendung lesbar sein.',
    'credentials_path_not_service_account' => 'Die Zugangsdatei des Dienstkontos muss die Werte client_email und private_key enthalten.',
    'credentials_path_valid' => 'Lesbare Dienstkonto-JSON-Datei',
    'enabled' => 'GA4-Reports-Berichte aktivieren',
    'enabled_helper' => 'Schaltet GA4 Reports ein oder aus.',
    'fieldset' => 'GA4 Reports',
    'property_id' => 'GA4-Property-ID',
    'property_id_helper' => 'Verwenden Sie die numerische GA4-Property-ID ohne das Präfix properties/.',
    'route_slug' => 'Slug der Admin-Seite',
    'route_slug_helper' => 'Legen Sie den URL-Slug fest, der für die Admin-Seite von GA4 Reports verwendet wird.',
    'sync_cron' => 'Synchronisierungsplan',
    'sync_cron_helper' => 'Cron-Ausdruck für die geplante GA4-Synchronisierung. Standard ist 0 2 * * * für 02:00 Uhr täglich.',
    'sync_days' => 'Synchronisierungszeitraum',
    'sync_days_helper' => 'Legen Sie die Anzahl der Tage im Standard-Synchronisierungszeitraum fest, einschließlich gestern und rückwärts gezählt.',
    'title' => 'Einstellungen für GA4 Reports',
];
