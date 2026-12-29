<?php

namespace App\Game\Combat;

use App\Enums\Building;
use App\Enums\MovementType;
use App\Enums\Perspective;
use App\Enums\ReportType;
use App\Enums\Resource;
use App\Enums\Unit;
use App\Game\Economy;
use App\Game\Garrison;
use App\Game\Movements;
use App\Game\TroopRules;
use App\Models\Movement;
use App\Models\Village;
use Carbon\CarbonImmutable;

/**
 * Ein Angriff erreicht sein Ziel: Kampf, Wall, Beute, Zustimmung, Heimweg.
 * Beide Dörfer sind gesperrt, das Ziel ist abgerechnet.
 */
class AttackResolver
{
    public function __construct(
        private readonly CombatRules $rules,
        private readonly TroopRules $troops,
        private readonly Garrison $garrison,
        private readonly Movements $movements,
        private readonly Conquest $conquest,
        private readonly ReportWriter $reports,
        private readonly Reconnaissance $reconnaissance,
    ) {}

    public function resolve(Movement $movement, Village $home, Village $target, CarbonImmutable $time): void
    {
        $sent = $movement->amounts();
        $groups = $this->garrison->groupsAt($target->id);
        $wallBefore = $target->level(Building::Wall);

        $result = $this->rules->battle($sent, $groups, $wallBefore);

        foreach ($result->defendersLost as $homeId => $lost) {
            $this->garrison->remove($target->id, $homeId, $lost);
        }
        if ($result->wallAfter !== $wallBefore) {
            $target->setLevel(Building::Wall, $result->wallAfter);
        }

        $survivors = $this->subtract($sent, $result->attackersLost);
        $loyaltyBefore = $target->loyalty;
        // Vor einer Eroberung festhalten: Danach heißt der Besitzer anders.
        $defender = clone $target;

        $conquered = $result->won && ($survivors[Unit::Governor->value] ?? 0) > 0 && $home->user_id !== null
            && $this->conquest->persuade($target);

        $loot = [];
        if ($conquered) {
            // Ein Statthalter bleibt als Verwalter, der Rest sichert das Dorf.
            $survivors[Unit::Governor->value]--;
            $this->conquest->takeOver($target, $home->user_id, $time);
            $this->garrison->add($target->id, $home->id, $survivors);
        } elseif ($survivors !== []) {
            if ($result->won) {
                $loot = $this->plunder($target, $survivors);
            }
            $arrival = $time->addMilliseconds($this->troops->travelMs(Movements::distance($home, $target), $survivors));
            $this->movements->start(MovementType::Return, $home->id, $target->id, $home->id, $survivors, $time, $arrival, $loot);
        }

        // Späher sehen sich nach dem Kampf um: Sie melden, was nach der Plünderung übrig ist.
        $scouts = $sent[Unit::Scout->value] ?? 0;
        $scoutsLeft = $scouts - ($result->attackersLost[Unit::Scout->value] ?? 0);

        $facts = ['won' => $result->won, 'conquered' => $conquered];
        $this->reports->write(ReportType::Attack, $home, $defender, $time, [
            ...$facts,
            'survivors' => $survivors !== [] || $conquered,
            'sent' => $sent,
            'lost' => $result->attackersLost,
            'defenders' => $this->total($groups),
            'defenders_lost' => $this->total($result->defendersLost),
            'wall' => [$wallBefore, $result->wallAfter],
            'loot' => $loot,
            'scouted' => $scoutsLeft > 0 && ! $conquered ? $this->reconnaissance->explore($target, $scoutsLeft / $scouts) : null,
            'carry' => $this->rules->sum($survivors, 'carry'),
            'loyalty' => $target->loyalty !== $loyaltyBefore ? [$loyaltyBefore, $conquered ? 0 : $target->loyalty] : null,
        ], array_filter([
            $home->user_id ?? 0 => Perspective::Attacker,
            $defender->user_id ?? 0 => Perspective::Defender,
        ], fn (int $id): bool => $id > 0, ARRAY_FILTER_USE_KEY));

        $this->informSupporters($home, $defender, $time, $groups, $result, $facts);
    }

    /**
     * @param  array<string, int>  $survivors
     * @return array<string, int>
     */
    private function plunder(Village $target, array $survivors): array
    {
        $stock = [];
        foreach (Resource::cases() as $resource) {
            $stock[$resource->value] = intdiv($target->{$resource->value}, Economy::MILLI);
        }
        $loot = $this->rules->loot($stock, $target->level(Building::Hideout), $survivors);
        $target->pay($loot);

        return $loot;
    }

    /**
     * Wer Truppen im Dorf stehen hatte, erfährt nur von den eigenen.
     *
     * @param  array<int, array<string, int>>  $groups
     * @param  array<string, bool>  $facts
     */
    private function informSupporters(Village $home, Village $defender, CarbonImmutable $time, array $groups, BattleResult $result, array $facts): void
    {
        $owners = Village::whereKey(array_keys($groups))->pluck('user_id', 'id');

        $own = [];
        foreach ($groups as $homeId => $units) {
            $owner = $owners[$homeId];
            if ($owner !== null && $owner !== $defender->user_id) {
                $own[$owner]['sent'][] = $units;
                $own[$owner]['lost'][] = $result->defendersLost[$homeId];
            }
        }
        foreach ($own as $userId => $troops) {
            $this->reports->write(ReportType::Support, $home, $defender, $time, [
                ...$facts,
                'sent' => $this->total($troops['sent']),
                'lost' => $this->total($troops['lost']),
            ], [$userId => Perspective::Defender]);
        }
    }

    /**
     * @param  array<string, int>  $amounts
     * @param  array<string, int>  $lost
     * @return array<string, int> nur Einheiten, von denen noch welche leben
     */
    private function subtract(array $amounts, array $lost): array
    {
        foreach ($lost as $unit => $amount) {
            $amounts[$unit] -= $amount;
        }

        return array_filter($amounts);
    }

    /**
     * @param  array<int, array<string, int>>  $groups
     * @return array<string, int>
     */
    private function total(array $groups): array
    {
        $total = [];
        foreach ($groups as $units) {
            foreach ($units as $unit => $amount) {
                $total[$unit] = ($total[$unit] ?? 0) + $amount;
            }
        }

        return $total;
    }
}
