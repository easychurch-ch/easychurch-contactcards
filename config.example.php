<?php
// Vorlage für config.local.php (nicht im Git). Nur Werte eintragen, die vom Standard abweichen.
// Statt dieser Datei gehen auch Umgebungsvariablen: CONTACTCARDS_<NAME>, z. B. CONTACTCARDS_MODE.
return [
    // 'standalone' (eigene Anmeldung mit PIN) oder 'plugin' (eingebettet im Portal easychurch)
    'mode' => 'standalone',

    // Öffentliche Adresse. Sie wird in die QR-Codes gedruckt und lässt sich danach nicht mehr ändern.
    // Im Plugin-Betrieb leer lassen (= /plugins/contactcards des Portals) oder die feste Kurzadresse eintragen.
    'base_url' => 'https://karten.example.ch',

    // Datenordner mit Datenbank, Log, Geheimschlüssel und Fotos. Ausserhalb der abrufbaren Dateien.
    // 'data_dir' => '/var/lib/contactcards',

    // Nur Plugin-Betrieb. api_key und die Adresse liefert das Portal in easychurch.key.php.
    // 'portal_url'    => 'https://portal.example.ch/easychurch',
    // 'api_url'       => 'http://localhost/easychurch/api/plugin/v1',  // z. B. wenn der Server das Portal nicht über die öffentliche Adresse erreicht
    // 'secret'        => '',   // Geheimnis für Ticket (HS256) und Hooks; steht normal in easychurch.key.php
    // 'ticket_issuer' => '',   // erwarteter Aussteller (iss)
];
