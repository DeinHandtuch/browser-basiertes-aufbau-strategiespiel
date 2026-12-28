<?php

return [

    // Verteidigung x (1 + wall_bonus x Wallstufe)
    'wall_bonus' => 0.05,

    // Verluste des Siegers = (schwächere Seite / stärkere Seite)^loss_exponent
    'loss_exponent' => 1.5,

    // Rammböcke wirken vor dem Kampf. Um Stufe s abzutragen, braucht es
    // base x growth^(s-1) Rammböcke, von oben gezählt. Höchstens max_share
    // des Walls fällt je Angriff.
    'rams' => ['base' => 2, 'growth' => 1.1, 'max_share' => 0.5],

    // Je Rohstoff schützt das Versteck base x growth^(Stufe-1) Einheiten.
    'hideout' => ['base' => 150, 'growth' => 1.35],

    // Zustimmung: Ein siegreicher Angriff mit Statthalter senkt sie um
    // drop_min bis drop_max. Bei 0 ist das Dorf erobert.
    'loyalty' => [
        'max' => 100,
        'drop_min' => 25,
        'drop_max' => 33,
        // Vorgabe für neue Welten, mal deren Geschwindigkeit. Je Welt änderbar in der Verwaltung.
        'regeneration_per_hour' => 1,
        'after_conquest' => 25,
    ],

    // Ab diesem Anteil überlebender Späher erfährt man auch ...
    // (Rohstoffe und Truppen im Dorf melden sie immer)
    'spy' => [
        'buildings' => 0.5,
        'troops_away' => 0.8,
    ],

];
