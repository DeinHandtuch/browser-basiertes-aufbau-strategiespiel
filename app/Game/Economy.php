<?php

namespace App\Game;

use Closure;

/**
 * Reine Rechenregeln für Rohstoffe, ohne Datenbank.
 *
 * Bestände sind ganze Tausendstel ("Milli"): 1 Holz = 1000. So geht bei
 * häufigem Abrechnen fast nichts durch Runden verloren.
 */
final readonly class Economy
{
    public const int MILLI = 1000;

    public function __construct(
        private int $productionBase,
        private float $productionGrowth,
        private int $storageBase,
        private float $storageGrowth,
        private float|Closure $speed,
    ) {}

    /** Rechnet mit einem festen Tempo statt mit dem der aktuellen Welt. */
    public function atSpeed(float $speed): self
    {
        return new self($this->productionBase, $this->productionGrowth, $this->storageBase, $this->storageGrowth, $speed);
    }

    /** Geschwindigkeit in Hundertsteln, damit ganzzahlig gerechnet wird. */
    private function speedPercent(): int
    {
        $speed = $this->speed instanceof Closure ? ($this->speed)() : $this->speed;

        return $speed <= 0 ? 0 : max(1, (int) round(100 * $speed));
    }

    /** Produktion pro Stunde bei Geschwindigkeit 1. */
    public function productionPerHour(int $level): int
    {
        return $level < 1 ? 0 : (int) round($this->productionBase * $this->productionGrowth ** ($level - 1));
    }

    /** Tatsächliche Produktion pro echter Stunde, für die Anzeige. */
    public function effectivePerHour(int $level): float
    {
        return $this->productionPerHour($level) * $this->speedPercent() / 100;
    }

    /** Lagerplatz je Rohstoff in ganzen Einheiten. */
    public function storageCapacity(int $level): int
    {
        return $level < 1 ? 0 : (int) round($this->storageBase * $this->storageGrowth ** ($level - 1));
    }

    /**
     * Bestand nach Ablauf der Zeit: min(Lager, Bestand + Rate x Zeit).
     *
     * @param  int  $milli  Bestand in Tausendsteln
     * @param  int  $elapsedMs  vergangene Millisekunden, negativ zählt als 0
     */
    public function stockAfter(int $milli, int $mineLevel, int $storageLevel, int $elapsedMs): int
    {
        $capacity = $this->storageCapacity($storageLevel) * self::MILLI;

        // Rate/Std x Tempo x ms x 1000 Milli / 3.600.000 ms, gekürzt
        $product = $this->productionPerHour($mineLevel) * $this->speedPercent() * max(0, $elapsedMs);
        if (is_float($product)) {
            return $capacity; // Zahl zu groß für PHP: Das Lager ist längst voll.
        }

        return min($capacity, $milli + intdiv($product, 360_000));
    }

    /**
     * Millisekunden, bis das Lager voll ist; null, wenn es so nie voll wird.
     *
     * @param  list<array{ms: int, amount: int}>  $deliveries  was noch unterwegs ist, nach Ankunft sortiert, in ganzen Einheiten
     */
    public function msUntilFull(int $milli, int $mineLevel, int $storageLevel, array $deliveries = []): ?int
    {
        $capacity = $this->storageCapacity($storageLevel) * self::MILLI;
        $passed = 0;
        foreach ($deliveries as $delivery) {
            $wait = max(0, $delivery['ms'] - $passed);
            $full = $this->msUntil($milli, $capacity, $mineLevel);
            if ($full !== null && $full <= $wait) {
                return $passed + $full;
            }
            $milli = $this->stockAfter($milli, $mineLevel, $storageLevel, $wait) + $delivery['amount'] * self::MILLI;
            $passed += $wait;
        }
        $full = $this->msUntil($milli, $capacity, $mineLevel);

        return $full === null ? null : $passed + $full;
    }

    /** Millisekunden, bis der Zielbestand erreicht ist (ohne Lagergrenze). */
    public function msUntil(int $milli, int $targetMilli, int $mineLevel): ?int
    {
        $missing = $targetMilli - $milli;
        $rate = $this->productionPerHour($mineLevel) * $this->speedPercent();

        return match (true) {
            $missing <= 0 => 0,
            $rate === 0 => null,
            default => (int) ceil($missing * 360_000 / $rate),
        };
    }
}
