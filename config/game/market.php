<?php

return [

    // Jede Stufe des Markts bringt so viele Händler
    'merchants_per_level' => 1,

    // So viele Rohstoffe trägt ein Händler
    'capacity' => 1000,

    // Laufzeit eines Händlers in Minuten je Feld, bei Geschwindigkeit 1
    'minutes_per_field' => 6,

    // Höchstens so ungleich darf ein Tausch sein: 3 erlaubt 1:3 bis 3:1
    'max_ratio' => 3,

    // Gleichzeitige Angebote je Dorf und Pakete je Angebot
    'max_offers' => 10,
    'max_lots' => 50,

];
