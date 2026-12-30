<?php

return [

    /*
    | Anfragelimits gegen Missbrauch. "Adresse" meint die IP-Adresse.
    */
    'limits' => [
        // Alle Seitenaufrufe pro Minute, je Spieler (sonst je Adresse)
        'requests_per_minute' => 120,
        // Nachfragen offener Seiten nach Neuem, zählen nicht zu den Seitenaufrufen
        'live_per_minute' => 120,
        // Fehlgeschlagene Anmeldungen pro Minute, je E-Mail und Adresse
        'login_attempts' => 5,
        // Alle Anmeldeversuche pro Minute, je Adresse
        'logins_per_minute' => 20,
        // Abgeschickte Registrierungen pro Stunde, je Adresse
        'registrations_per_hour' => 20,
        // Angeforderte E-Mails pro Minute, je Spieler (sonst je Adresse)
        'mails_per_minute' => 3,
        // Nachrichten, Forumsbeiträge und Einladungen pro Minute, je Spieler
        'writes_per_minute' => 10,
        // Neue Unterhaltungen pro Stunde, je Spieler
        'conversations_per_hour' => 30,
    ],

    /*
    | Namen, die niemand registrieren darf (Vergleich in Kleinbuchstaben).
    */
    'reserved_names' => [
        'admin', 'administrator', 'moderator', 'support', 'system', 'spielleitung', 'verlassen',
    ],

];
