<?php

namespace App\Game\Combat;

use App\Enums\Unit;

/**
 * Probiert Kämpfe mit denselben Regeln aus, die auch im Spiel gelten.
 */
final readonly class Simulator
{
    /** Bis zu diesem Anteil eigener Verluste gilt ein Sieg als günstig. */
    public const float LOW_LOSSES = 0.1;

    public function __construct(private CombatRules $rules) {}

    /**
     * @param  array<string, int>  $attackers  nur Einheiten mit mindestens einer
     * @param  array<string, int>  $defenders
     * @return array<string, mixed>
     */
    public function run(array $attackers, array $defenders, int $wall): array
    {
        $scouts = $attackers[Unit::Scout->value] ?? 0;
        // Späher allein greifen nicht an, sie spionieren.
        if ($scouts > 0 && count($attackers) === 1) {
            return ['spy' => true, 'sent' => $scouts, 'lost' => $this->rules->scoutsLost($scouts, $defenders[Unit::Scout->value] ?? 0)];
        }

        $battle = $this->rules->battle($attackers, [$defenders], $wall);
        $survivors = [];
        foreach ($attackers as $unit => $amount) {
            $survivors[$unit] = $amount - $battle->attackersLost[$unit];
        }

        return [
            'spy' => false,
            'battle' => $battle,
            'attack' => $this->rules->sum($attackers, 'attack'),
            'defense' => $this->rules->defense([$defenders], $battle->wallAfter),
            'carry' => $this->rules->sum($survivors, 'carry'),
            'governor' => $battle->won && ($survivors[Unit::Governor->value] ?? 0) > 0,
            'mixture' => $attackers === [] ? null : $this->smallestMixture($attackers, $defenders, $wall),
            'needed' => $this->needed($attackers, $defenders, $battle->wallAfter),
        ];
    }

    /**
     * Die kleinste Armee in derselben Zusammensetzung, die noch gewinnt.
     *
     * @param  array<string, int>  $attackers
     * @param  array<string, int>  $defenders
     * @return array<string, int>
     */
    private function smallestMixture(array $attackers, array $defenders, int $wall): array
    {
        // In Tausendsteln der eingegebenen Armee, damit es auch bei großen genau ist.
        $army = fn (int $share): array => array_map(fn (int $amount): int => (int) ceil($amount * $share / 1000), $attackers);
        $wins = fn (int $share): bool => $this->rules->battle($army($share), [$defenders], $wall)->won;

        $enough = 1;
        while (! $wins($enough)) {
            $enough *= 2;
        }
        $tooFew = intdiv($enough, 2);
        while ($enough - $tooFew > 1) {
            $middle = intdiv($enough + $tooFew, 2);
            $wins($middle) ? $enough = $middle : $tooFew = $middle;
        }

        return $army($enough);
    }

    /**
     * Wie viele Truppen einer einzigen Einheit nötig sind. Die eingegebenen
     * Rammböcke ziehen mit, ihr Schaden am Wall steckt schon in $wall.
     *
     * @param  array<string, int>  $attackers
     * @param  array<string, int>  $defenders
     * @return array<string, array{win: int, cheap: int}>
     */
    private function needed(array $attackers, array $defenders, int $wall): array
    {
        $defense = $this->rules->defense([$defenders], $wall);
        $rams = $this->rules->sum(array_intersect_key($attackers, [Unit::Ram->value => 0]), 'attack');

        $needed = [];
        foreach ([Unit::Axeman, Unit::Rider, Unit::Shieldbearer, Unit::Spearman] as $unit) {
            $attack = $unit->stat('attack');
            $needed[$unit->value] = [
                'win' => max(1, (int) floor(($defense - $rams) / $attack) + 1),
                'cheap' => max(1, (int) ceil(($this->rules->attackForLosses($defense, self::LOW_LOSSES) - $rams) / $attack)),
            ];
        }

        return $needed;
    }
}
