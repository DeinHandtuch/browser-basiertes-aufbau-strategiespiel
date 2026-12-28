<?php

namespace App\Game;

use App\Models\Village;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

class WorldMap
{
    public function __construct(private readonly Worlds $worlds) {}

    /** Luftlinie zwischen zwei Feldern. */
    /** Größe der Burg auf der Karte, 0 bis 4. */
    public static function stage(int $points): int
    {
        return min(4, intdiv(max(0, $points), config('game.world.map_stage_points')));
    }

    public static function distance(int $x1, int $y1, int $x2, int $y2): float
    {
        return sqrt(($x1 - $x2) ** 2 + ($y1 - $y2) ** 2);
    }

    /**
     * Sucht ein freies Feld, von der Kartenmitte nach außen, und legt dort ein
     * Dorf an.
     *
     * @param  Closure(int, int): Village  $create  bekommt x und y
     */
    public function settle(Closure $create): Village
    {
        $size = config('game.world.size');
        $center = ($size - 1) / 2;
        // Fläche des Kreises = Dörfer / Dichte; 20 als Puffer für den Anfang
        $radius = sqrt((Village::where('world_id', $this->worlds->id())->count() + 20) / (config('game.world.settlement_density') * M_PI));

        for ($attempt = 0; $attempt < 1000; $attempt++) {
            // Die Wurzel verteilt die Punkte gleichmäßig über die Kreisfläche.
            $distance = $radius * sqrt(random_int(0, 1_000_000) / 1_000_000);
            $angle = 2 * M_PI * random_int(0, 999_999) / 1_000_000;
            $x = (int) round($center + $distance * cos($angle));
            $y = (int) round($center + $distance * sin($angle));
            // Bei belegten Feldern langsam ausweichen, höchstens bis in die Ecken.
            $radius = min($radius * 1.01, $size * 0.75);

            if ($x < 0 || $y < 0 || $x >= $size || $y >= $size || Village::where(['world_id' => $this->worlds->id(), 'x' => $x, 'y' => $y])->exists()) {
                continue;
            }

            try {
                return $create($x, $y);
            } catch (UniqueConstraintViolationException) {
                // Ein anderer war schneller, nächstes Feld versuchen.
            }
        }

        throw new RuntimeException('Kein freies Feld auf der Karte gefunden.');
    }
}
