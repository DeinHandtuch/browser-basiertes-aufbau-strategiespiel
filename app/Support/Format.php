<?php

namespace App\Support;

class Format
{
    /** 12345.6 wird zu "12.345", immer abgerundet. */
    public static function number(int|float $value): string
    {
        return number_format(floor($value), 0, ',', '.');
    }

    /** 3.1622 wird zu "3,2". */
    public static function decimal(float $value): string
    {
        return number_format($value, 1, ',', '.');
    }

    /** Kurz für enge Stellen: 12.345 wird zu "12k", 1.200.000 zu "1,2M". */
    public static function short(int $value): string
    {
        return match (true) {
            $value >= 1_000_000 => self::factor(floor($value / 100_000) / 10).'M',
            $value >= 10_000 => intdiv($value, 1000).'k',
            default => self::number($value),
        };
    }

    /** Geschwindigkeit ohne überflüssige Nullen: 1, 1,5 oder 100. */
    public static function factor(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }

    /** 336 wird zu "14 Tage", 1.5 zu "1,5 Stunden". */
    public static function hours(float $hours): string
    {
        [$value, $one, $many] = $hours >= 48 && fmod($hours, 24) === 0.0 ? [$hours / 24, 'Tag', 'Tage'] : [$hours, 'Stunde', 'Stunden'];

        return self::factor($value).' '.($value === 1.0 ? $one : $many);
    }

    /** Dauer als Stunden:Minuten:Sekunden, z. B. "17:05:09". */
    public static function duration(int $milliseconds): string
    {
        $seconds = (int) ceil(max(0, $milliseconds) / 1000);

        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }
}
