<?php

return [

    'tribe' => [
        'max_members' => 50,
        'max_invitations' => 50,
    ],

    // Empfänger je Unterhaltung, ohne den Absender
    'max_recipients' => 10,

    // Zeichen je Nachricht, Forumsbeitrag und Stammesbeschreibung
    'max_text' => 5000,

    // Spielerprofile. Der Browser verkleinert Bilder vor dem Hochladen auf 256 x 256.
    'profile' => [
        'max_text' => 1000,
        'max_kilobytes' => 300,
        'min_side' => 32,
        'max_side' => 1024,
    ],

    // Einträge je Seite in Rangliste, Forum, Nachrichten und Markt
    'per_page' => 25,

];
