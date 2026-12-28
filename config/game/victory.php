<?php

/*
| Siegziele. Die Werte sind Vorschläge im Formular der Verwaltung und gelten
| nicht rückwirkend. Alle Zeiten sind echte Zeit, egal wie schnell die Welt läuft.
*/
return [

    // Ein Stamm hält so viel Prozent aller Spielerdörfer so viele Tage lang.
    // Vorher zählt es nicht: erst nach min_days und ab min_villages Spielerdörfern.
    'tribe' => ['percent' => 60, 'hold_days' => 14, 'min_days' => 30, 'min_villages' => 50],

    // Dasselbe für einen einzelnen Spieler, die Haltezeit hier in Stunden
    'player' => ['percent' => 30, 'hold_hours' => 24, 'min_days' => 3, 'min_villages' => 50],

    // Nach so vielen Tagen gewinnt, wer die meisten Punkte hat.
    'round' => ['days' => 60],

    // Wer erst so kurz vor dem Sieg in den Stamm kam, zählt nicht als Sieger.
    // Bei kurzen Runden ist es höchstens die halbe Halte- oder Rundenzeit.
    'latecomer_hours' => 72,

    // Siege auf der Startseite
    'hall_size' => 10,

];
