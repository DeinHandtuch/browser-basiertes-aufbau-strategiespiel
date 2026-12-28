<?php

return [

    /*
    | Produktion pro Stunde = base x growth^(Stufe-1), je Mine und Rohstoff.
    */
    'production' => ['base' => 40, 'growth' => 1.15],

    /*
    | Lagerplatz je Rohstoff = base x growth^(Stufe-1)
    | growth ist so gewählt, dass Stufe 30 genau 400.000 fasst.
    */
    'storage' => ['base' => 1200, 'growth' => 1.2217879],

    /*
    | Rohstoffe, mit denen ein neues Dorf beginnt.
    */
    'start_resources' => ['wood' => 500, 'clay' => 500, 'iron' => 500],

];
