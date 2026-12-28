<?php

/*
| Erkennung von Mehrfachkonten. Das Spiel sammelt nur Hinweise, entscheiden
| muss immer ein Mensch: Auch Geschwister teilen sich Anschluss und Gerät.
*/
return [

    // So lange bleiben Anmeldespuren gespeichert (IP-Adresse und Browser, sichtbar für Admins)
    'login_days' => 30,

    // Tabellen mit allen Besuchern im Ordner "besucher", eine Datei je Tag.
    // Wer hier etwas ändert, muss die Datenschutzerklärung anpassen.
    'visitors' => [
        'enabled' => (bool) env('VISITOR_LOG', true),
        'folder' => base_path('besucher'),
        // Danach wird die Datei gelöscht
        'days' => 14,
        // So viele Einträge je Adresse und Tag, und so groß wird eine Datei höchstens
        'max_per_address' => 50,
        'max_megabytes' => 20,
    ],

    // Netze mit mehr Spielern am selben Tag zählen nicht, z. B. Schulen oder Mobilfunk
    'max_shared_players' => 10,

    // Punkte je Tag am selben Anschluss und zusätzlich je Tag mit gleichem Browser
    'points_same_network' => 6,
    'points_same_browser' => 6,
    // Es zählen höchstens so viele Tage
    'max_days' => 5,

    // Einseitige Lieferungen: ab dieser Menge, wenn so viel Prozent in eine Richtung gehen
    'one_sided_min' => 5000,
    'one_sided_percent' => 80,
    'points_one_sided' => 40,

    // Ab dieser Punktzahl erscheint ein Hinweis in der Verwaltung
    'flag_score' => 40,

    // Auswahl für Sperren in Tagen, 0 = dauerhaft
    'ban_days' => [1, 3, 7, 30, 0],

    // Erledigte Ereignisse, Bewegungen und Transporte nach so vielen Tagen löschen
    'keep_finished_days' => 30,

];
