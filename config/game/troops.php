<?php

return [

    // Plätze des Bauernhofs = base x growth^(Stufe-1), auf Stufe 30 genau 24.000
    'population' => ['base' => 240, 'growth' => 1.1721022975],

    // Jede Stufe über der nötigen multipliziert die Ausbildungszeit hiermit
    'training_factor' => 0.95,

    // So viele Aufträge dürfen je Ausbildungsgebäude gleichzeitig laufen
    'queue_size' => 5,

    // Höchstmenge je Auftrag
    'max_per_order' => 10000,

    // So lange lassen sich losgeschickte Truppen zurückrufen, bei Truppentempo 1
    'recall_minutes' => 10,

];
