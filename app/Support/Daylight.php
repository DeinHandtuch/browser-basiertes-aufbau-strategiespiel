<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Tag oder Nacht nach dem echten Sonnenstand am Ort aus config/game/world.php.
 */
final readonly class Daylight
{
    private function __construct(public bool $isNight, public ?CarbonImmutable $changesAt) {}

    /** Für Spieler, die Tag und Nacht abgeschaltet haben. */
    public static function always(): self
    {
        return new self(false, null);
    }

    public static function at(CarbonInterface $time): self
    {
        ['latitude' => $latitude, 'longitude' => $longitude] = config('game.world.sun');

        // Die Tage davor und danach mitnehmen, damit es immer einen nächsten Wechsel gibt.
        $changes = [];
        foreach ([-1, 0, 1, 2] as $day) {
            $info = date_sun_info($time->getTimestamp() + $day * 86_400, $latitude, $longitude);
            foreach (['sunrise' => false, 'sunset' => true] as $key => $nightAfter) {
                // Nahe den Polen geht die Sonne manchmal gar nicht auf oder unter.
                if (is_int($info[$key])) {
                    $changes[$info[$key]] = $nightAfter;
                }
            }
        }
        ksort($changes);

        foreach ($changes as $at => $nightAfter) {
            if ($at > $time->getTimestamp()) {
                return new self(! $nightAfter, CarbonImmutable::createFromTimestamp($at));
            }
        }

        return new self($changes === [] && date_sun_info($time->getTimestamp(), $latitude, $longitude)['sunrise'] === false, null);
    }
}
