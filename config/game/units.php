<?php

/*
| Alle Einheiten in der Reihenfolge der Anzeige.
| attack, defense   = Kampfwerte
| minutes_per_field = Laufzeit pro Feld, die langsamste Einheit bestimmt das Tempo
| carry             = Tragkraft für Beute
| population        = Bevölkerung, die der Bauernhof ernähren muss
| seconds           = Ausbildungszeit bei Gebäudestufe level und Geschwindigkeit 1
| building, level   = wo und ab welcher Stufe ausgebildet wird
*/
return [
    'spearman' => [
        'name' => 'Speerträger',
        'attack' => 10, 'defense' => 20, 'minutes_per_field' => 18, 'carry' => 25, 'population' => 1,
        'cost' => ['wood' => 45, 'clay' => 20, 'iron' => 25],
        'seconds' => 360,
        'building' => 'barracks', 'level' => 1,
    ],
    'axeman' => [
        'name' => 'Axtkämpfer',
        'attack' => 35, 'defense' => 10, 'minutes_per_field' => 18, 'carry' => 10, 'population' => 1,
        'cost' => ['wood' => 50, 'clay' => 25, 'iron' => 55],
        'seconds' => 540,
        'building' => 'barracks', 'level' => 2,
    ],
    'shieldbearer' => [
        'name' => 'Schildkämpfer',
        'attack' => 20, 'defense' => 45, 'minutes_per_field' => 22, 'carry' => 15, 'population' => 1,
        'cost' => ['wood' => 40, 'clay' => 60, 'iron' => 45],
        'seconds' => 600,
        'building' => 'barracks', 'level' => 3,
    ],
    'scout' => [
        'name' => 'Späher',
        'attack' => 0, 'defense' => 2, 'minutes_per_field' => 9, 'carry' => 0, 'population' => 2,
        'cost' => ['wood' => 40, 'clay' => 55, 'iron' => 45],
        'seconds' => 480,
        'building' => 'stable', 'level' => 1,
    ],
    'rider' => [
        'name' => 'Kavallerie',
        'attack' => 120, 'defense' => 40, 'minutes_per_field' => 10, 'carry' => 80, 'population' => 4,
        'cost' => ['wood' => 160, 'clay' => 110, 'iron' => 220],
        'seconds' => 1440,
        'building' => 'stable', 'level' => 3,
    ],
    'ram' => [
        'name' => 'Rammbock',
        'attack' => 2, 'defense' => 20, 'minutes_per_field' => 30, 'carry' => 0, 'population' => 5,
        'cost' => ['wood' => 280, 'clay' => 160, 'iron' => 220],
        'seconds' => 2700,
        'building' => 'workshop', 'level' => 1,
    ],
    'governor' => [
        'name' => 'Statthalter',
        'attack' => 30, 'defense' => 100, 'minutes_per_field' => 35, 'carry' => 0, 'population' => 100,
        'cost' => ['wood' => 30000, 'clay' => 35000, 'iron' => 28000],
        'seconds' => 28800,
        'building' => 'residence', 'level' => 1,
    ],
];
