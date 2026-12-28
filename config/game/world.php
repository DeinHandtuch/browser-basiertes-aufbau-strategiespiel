<?php

return [

    /*
    | Tempo der ersten Welt, gilt nur beim allerersten Einrichten. Weitere
    | Welten mit eigenem Tempo legt ein Admin in der Verwaltung an. 100 heißt:
    | Alles läuft hundertmal so schnell.
    */
    'speed' => max(0.01, (float) env('GAME_SPEED', 1)),

    /*
    | Kantenlänge der Karte. Koordinaten laufen von 0 bis size - 1.
    */
    'size' => 500,

    /*
    | Neue Dörfer entstehen von der Kartenmitte nach außen. Der Wert gibt an,
    | welcher Anteil der Felder dabei ungefähr besiedelt wird.
    */
    'settlement_density' => 0.1,

    /*
    | Verlassene Dörfer als erste Plünderziele. Der Worker ergänzt sie, bis es
    | initial + per_player x Spieler sind.
    | per_player ist die Vorgabe für neue Welten und je Welt in der Verwaltung änderbar.
    | levels: Stufen von ... bis, zufällig.
    */
    'abandoned' => [
        // Verlassene Dörfer bauen sich langsam selbst aus: eine Stufe je so viele
        // Stunden bei Weltgeschwindigkeit 1 und Wachstum 1. Das Wachstum stellst
        // du je Welt in der Verwaltung ein. max: weiter wachsen sie nicht.
        'growth' => [
            'hours' => 12,
            'max' => [
                'headquarters' => 15,
                'woodcutter' => 20,
                'clay_pit' => 20,
                'iron_mine' => 20,
                'storage' => 20,
                'farm' => 15,
                'hideout' => 5,
                'barracks' => 5,
                'wall' => 10,
                'market' => 5,
            ],
        ],
        'name' => 'Verlassenes Dorf',
        'initial' => 40,
        'per_player' => 3,
        'levels' => [
            'headquarters' => [1, 5],
            'woodcutter' => [1, 7],
            'clay_pit' => [1, 7],
            'iron_mine' => [1, 7],
            'storage' => [1, 6],
            'farm' => [1, 5],
            'hideout' => [0, 2],
        ],
    ],

    /*
    | Anfängerschutz in Stunden bei Geschwindigkeit 1. Nur die Vorgabe für neue
    | Welten, je Welt in der Verwaltung änderbar.
    */
    'protection_hours' => 72,

    /*
    | Zeitzone für die Anzeige. Gespeichert wird immer in UTC.
    */
    'display_timezone' => 'Europe/Berlin',

    /*
    | Ort, nach dessen Sonnenauf- und -untergang die Dorfansicht zwischen Tag
    | und Nacht wechselt. Vorgabe ist die Mitte Deutschlands.
    */
    'sun' => ['latitude' => 51.16, 'longitude' => 10.45],

    /*
    | Alle so viele Punkte zeigt die Karte eine größere Burg. Es gibt fünf Bilder:
    | public/img/village.svg und village-1.svg bis village-4.svg.
    */
    'map_stage_points' => 12000,

];
