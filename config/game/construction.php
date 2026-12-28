<?php

return [

    // Kosten einer Stufe = Basiskosten x cost_growth^(Stufe-1)
    'cost_growth' => 1.25,

    // Bauzeit einer Stufe = Basiszeit x time_growth^(Stufe-1)
    'time_growth' => 1.2,

    // Jede Stufe des Hauptgebäudes über 1 multipliziert die Bauzeit hiermit
    'headquarters_factor' => 0.95,

    // Wie stark die Bevölkerung der Gebäude erst auf hohen Stufen anfällt. Je
    // größer, desto weniger brauchen niedrige Stufen. Muss über 1 liegen.
    'population_curve' => 60,

    // So viele Aufträge passen in die Bauschleife eines Dorfs
    'queue_size' => 2,

    // Je Eintrag ein weiterer Platz, ab dieser Stufe des Hauptgebäudes
    'extra_slots' => [15],

    // Anteil der Kosten, den ein Abbruch erstattet, in Prozent
    'refund_percent' => 80,

    // Ab dieser Restzeit lässt sich ein Bauauftrag kostenlos sofort beenden, in
    // echten Sekunden. 0 schaltet es ab.
    'instant_finish_seconds' => 300,

    // So viele Punkte hat ein voll ausgebautes Dorf. Davor zählt der Anteil der
    // Rohstoffe, die schon verbaut sind.
    'max_points' => 48000,

];
