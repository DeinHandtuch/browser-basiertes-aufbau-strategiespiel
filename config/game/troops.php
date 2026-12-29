<?php

return [

    // Plätze des Bauernhofs = base x growth^(Stufe-1), auf Stufe 30 genau 24.000
    'population' => ['base' => 240, 'growth' => 1.1721022975],

    // Jede Stufe über der nötigen multipliziert die Ausbildungszeit hiermit
    'training_factor' => 0.95,

    // So viele Aufträge nimmt ein Ausbildungsgebäude an. Mit 1 bildet es immer
    // nur eine Einheit aus, mit mehr warten weitere Aufträge dahinter.
    'queue_size' => 1,

    // Anteil der Kosten, den ein Abbruch für noch nicht fertige Truppen
    // erstattet, in Prozent. Unter 100, damit niemand Rohstoffe vor
    // Plünderern in der Kaserne versteckt.
    'refund_percent' => 80,

    // Höchstmenge je Auftrag
    'max_per_order' => 10000,

    // So lange lassen sich losgeschickte Truppen zurückrufen, bei Truppentempo 1
    'recall_minutes' => 10,

];
