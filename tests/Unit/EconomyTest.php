<?php

namespace Tests\Unit;

use App\Game\Economy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EconomyTest extends TestCase
{
    private const int HOUR = 3_600_000;

    private function economy(float $speed = 1): Economy
    {
        return new Economy(40, 1.15, 1200, 1.2217879, $speed);
    }

    /** @return array<string, array{int, int, int}> */
    public static function levels(): array
    {
        return [
            'nicht gebaut' => [0, 0, 0],
            'Stufe 1' => [1, 40, 1200],
            'Stufe 2' => [2, 46, 1466],
            'Stufe 3' => [3, 53, 1791],
            'Stufe 10' => [10, 141, 7280],
            'Stufe 30' => [30, 2303, 400000],
        ];
    }

    #[DataProvider('levels')]
    public function test_production_and_storage_formulas(int $level, int $production, int $storage): void
    {
        $this->assertSame($production, $this->economy()->productionPerHour($level));
        $this->assertSame($storage, $this->economy()->storageCapacity($level));
    }

    public function test_stock_grows_with_time(): void
    {
        $economy = $this->economy();

        $this->assertSame(500_000, $economy->stockAfter(500_000, 1, 1, 0));
        $this->assertSame(540_000, $economy->stockAfter(500_000, 1, 1, self::HOUR));
        $this->assertSame(520_000, $economy->stockAfter(500_000, 1, 1, self::HOUR / 2));
    }

    public function test_speed_factor_multiplies_production(): void
    {
        $this->assertSame(400_000, $this->economy(100)->stockAfter(0, 1, 1, self::HOUR / 10));
        $this->assertSame(20_000, $this->economy(0.5)->stockAfter(0, 1, 1, self::HOUR));
        $this->assertSame(4000.0, $this->economy(100)->effectivePerHour(1));
    }

    public function test_stock_stops_exactly_at_capacity(): void
    {
        $economy = $this->economy();

        $this->assertSame(1_199_999, $economy->stockAfter(0, 1, 1, 30 * self::HOUR - 1));
        $this->assertSame(1_200_000, $economy->stockAfter(0, 1, 1, 30 * self::HOUR));
        $this->assertSame(1_200_000, $economy->stockAfter(0, 1, 1, 1000 * self::HOUR));
    }

    public function test_extreme_durations_do_not_overflow(): void
    {
        $this->assertSame(400_000_000, $this->economy(1000)->stockAfter(0, 30, 30, PHP_INT_MAX));
    }

    public function test_time_running_backwards_never_costs_resources(): void
    {
        $this->assertSame(500_000, $this->economy()->stockAfter(500_000, 1, 1, -self::HOUR));
    }

    public function test_frequent_settling_loses_almost_nothing(): void
    {
        $economy = $this->economy();
        $stock = 0;
        for ($i = 0; $i < 3600; $i++) {
            $stock = $economy->stockAfter($stock, 1, 1, 1000);
        }

        // Eine Stunde lang jede Sekunde abgerechnet: weniger als 1 von 40 fehlt.
        $this->assertGreaterThan(39_000, $stock);
        $this->assertLessThanOrEqual(40_000, $stock);
    }

    public function test_time_until_full_matches_stock(): void
    {
        $economy = $this->economy(3);
        $ms = $economy->msUntilFull(123_457, 7, 4);

        $this->assertSame($economy->storageCapacity(4) * 1000, $economy->stockAfter(123_457, 7, 4, $ms));
        $this->assertLessThan($economy->storageCapacity(4) * 1000, $economy->stockAfter(123_457, 7, 4, $ms - 1));
        $this->assertSame(0, $economy->msUntilFull(1_200_000, 1, 1));
        $this->assertNull($economy->msUntilFull(0, 0, 1));
    }

    public function test_deliveries_fill_the_storage_earlier(): void
    {
        $economy = new Economy(100, 1.0, 1000, 1.0, 1.0);
        $hour = 3_600_000;

        // 100 pro Stunde, Platz für 1000: ohne Lieferung 10 Stunden
        $this->assertSame(10 * $hour, $economy->msUntilFull(0, 1, 1));
        // 400 kommen nach einer Stunde an: noch 500 nach 1 Stunde, also 6 Stunden
        $this->assertSame(6 * $hour, $economy->msUntilFull(0, 1, 1, [['ms' => $hour, 'amount' => 400]]));
        $this->assertSame(3 * $hour, $economy->msUntilFull(0, 1, 1, [['ms' => $hour, 'amount' => 400], ['ms' => 2 * $hour, 'amount' => 300]]));
        // Voll in dem Moment, in dem die Händler ankommen
        $this->assertSame($hour, $economy->msUntilFull(0, 1, 1, [['ms' => $hour, 'amount' => 5000]]));
        // Vorher schon voll, die Lieferung ändert nichts
        $this->assertSame(10 * $hour, $economy->msUntilFull(0, 1, 1, [['ms' => 20 * $hour, 'amount' => 400]]));
        // Ohne eigene Produktion zählt nur, was gebracht wird
        $this->assertSame($hour, $economy->msUntilFull(600_000, 0, 1, [['ms' => $hour, 'amount' => 400]]));
        $this->assertNull($economy->msUntilFull(0, 0, 1, [['ms' => $hour, 'amount' => 400]]));
        // Schon da, nur noch nicht verbucht
        $this->assertSame(0, $economy->msUntilFull(0, 1, 1, [['ms' => -5, 'amount' => 1000]]));
    }
}
