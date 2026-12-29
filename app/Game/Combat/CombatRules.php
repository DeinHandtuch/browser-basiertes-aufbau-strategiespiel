<?php

namespace App\Game\Combat;

/**
 * Reine Kampfregeln, ohne Datenbank und ohne Zufall.
 */
final readonly class CombatRules
{
    /**
     * @param  array<string, array<string, mixed>>  $units  config/game/units.php
     * @param  array<string, mixed>  $rules  config/game/combat.php
     */
    public function __construct(private array $units, private array $rules) {}

    /**
     * Späher des Angreifers kämpfen nicht mit. Sie treffen nur auf Späher und
     * kommen auch dann zurück, wenn der Rest der Armee verliert.
     *
     * @param  array<string, int>  $attackers
     * @param  array<int, array<string, int>>  $defenders  je Heimatdorf eine Gruppe
     */
    public function battle(array $attackers, array $defenders, int $wallLevel): BattleResult
    {
        $wallAfter = $this->wallAfterRams($wallLevel, $attackers['ram'] ?? 0);

        $attack = $this->sum($attackers, 'attack');
        $defense = $this->defense($defenders, $wallAfter);

        $won = $attack > $defense;
        $winnerLosses = match (true) {
            $won => ($defense / $attack) ** $this->rules['loss_exponent'],
            $defense > 0 => ($attack / $defense) ** $this->rules['loss_exponent'],
            default => 0.0,
        };

        $attackersLost = $this->losses($attackers, $won ? $winnerLosses : 1.0);
        if (isset($attackers['scout'])) {
            $attackersLost['scout'] = $this->scoutsLost($attackers['scout'], array_sum(array_column($defenders, 'scout')));
        }

        return new BattleResult(
            won: $won,
            attackersLost: $attackersLost,
            defendersLost: array_map(fn (array $group): array => $this->losses($group, $won ? 1.0 : $winnerLosses), $defenders),
            wallAfter: $wallAfter,
        );
    }

    /**
     * Verteidigung samt Wall.
     *
     * @param  array<int, array<string, int>>  $defenders
     */
    public function defense(array $defenders, int $wallLevel): int|float
    {
        return array_sum(array_map(fn (array $group): int => $this->sum($group, 'defense'), $defenders))
            * (1 + $this->rules['wall_bonus'] * $wallLevel);
    }

    /** Umkehrung der Verlustformel: So viel Angriff braucht ein Sieg mit höchstens diesem Anteil Verlusten. */
    public function attackForLosses(int|float $defense, float $share): float
    {
        return $defense / $share ** (1 / $this->rules['loss_exponent']);
    }

    /**
     * Späher gegen Späher, nach derselben Verlustformel.
     *
     * @return int verlorene Späher des Angreifers
     */
    public function scoutsLost(int $attacking, int $defending): int
    {
        return $attacking > $defending
            ? (int) round($attacking * ($defending / $attacking) ** $this->rules['loss_exponent'])
            : $attacking;
    }

    public function wallAfterRams(int $wallLevel, int $rams): int
    {
        ['base' => $base, 'growth' => $growth, 'max_share' => $share] = $this->rules['rams'];
        $lowest = $wallLevel - (int) floor($wallLevel * $share);

        while ($wallLevel > $lowest && $rams >= ($needed = $base * $growth ** ($wallLevel - 1))) {
            $rams -= $needed;
            $wallLevel--;
        }

        return $wallLevel;
    }

    /** Einheiten je Rohstoff, die das Versteck schützt. */
    public function hidden(int $hideoutLevel): int
    {
        ['base' => $base, 'growth' => $growth] = $this->rules['hideout'];

        return $hideoutLevel < 1 ? 0 : (int) round($base * $growth ** ($hideoutLevel - 1));
    }

    /**
     * Teilt die Tragkraft im Verhältnis der erreichbaren Rohstoffe auf.
     *
     * @param  array<string, int>  $stock  ganze Einheiten je Rohstoff
     * @param  array<string, int>  $survivors
     * @return array<string, int>
     */
    public function loot(array $stock, int $hideoutLevel, array $survivors): array
    {
        $hidden = $this->hidden($hideoutLevel);
        $available = array_map(fn (int $amount): int => max(0, $amount - $hidden), $stock);
        $total = array_sum($available);
        $capacity = $this->sum($survivors, 'carry');

        if ($total <= $capacity) {
            return $available;
        }

        $loot = array_map(fn (int $amount): int => intdiv($amount * $capacity, $total), $available);
        // Durch das Abrunden bleiben höchstens zwei Plätze frei.
        foreach ($loot as $resource => $amount) {
            if (array_sum($loot) < $capacity && $amount < $available[$resource]) {
                $loot[$resource]++;
            }
        }

        return $loot;
    }

    /** @param  array<string, int>  $amounts */
    public function sum(array $amounts, string $stat): int
    {
        $sum = 0;
        foreach ($amounts as $unit => $amount) {
            $sum += $this->units[$unit][$stat] * $amount;
        }

        return $sum;
    }

    /**
     * @param  array<string, int>  $amounts
     * @return array<string, int>
     */
    private function losses(array $amounts, float $share): array
    {
        return array_map(fn (int $amount): int => (int) round($amount * $share), $amounts);
    }
}
