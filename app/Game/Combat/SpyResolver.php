<?php

namespace App\Game\Combat;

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

/** Späher erreichen ihr Ziel. */
class SpyResolver
{
    public function __construct(
        private readonly CombatRules $rules,
        private readonly TroopRules $troops,
        private readonly Garrison $garrison,
        private readonly Movements $movements,
        private readonly ReportWriter $reports,
    ) {}

    public function resolve(Movement $movement, Village $home, Village $target, CarbonImmutable $time): void
    {
        $scout = Unit::Scout->value;
        $sent = $movement->amounts()[$scout];
        $groups = $this->garrison->groupsAt($target->id);
        $lost = $this->rules->scoutsLost($sent, array_sum(array_column($groups, $scout)));
        $survivors = $sent - $lost;

        if ($survivors > 0) {
            $arrival = $time->addMilliseconds($this->troops->travelMs(Movements::distance($home, $target), [$scout => $survivors]));
            $this->movements->start(MovementType::Return, $home->id, $target->id, $home->id, [$scout => $survivors], $time, $arrival);
        }

        $recipients = [];
        if ($home->user_id !== null) {
            $recipients[$home->user_id] = Perspective::Attacker;
        }
        // Unbemerkt bleibt, wer niemanden verliert.
        if ($lost > 0 && $target->user_id !== null) {
            $recipients[$target->user_id] = Perspective::Defender;
        }

        $this->reports->write(ReportType::Spy, $home, $target, $time, [
            'sent' => [$scout => $sent],
            'lost' => [$scout => $lost],
            'found' => $survivors > 0 ? $this->findings($target, $groups, $survivors / $sent) : null,
        ], $recipients);
    }

    /**
     * @param  array<int, array<string, int>>  $groups
     * @return array<string, mixed>
     */
    private function findings(Village $target, array $groups, float $share): array
    {
        $found = ['resources' => [], 'troops' => []];
        foreach (Resource::cases() as $resource) {
            $found['resources'][$resource->value] = intdiv($target->{$resource->value}, Economy::MILLI);
        }
        foreach ($groups as $units) {
            foreach ($units as $unit => $amount) {
                $found['troops'][$unit] = ($found['troops'][$unit] ?? 0) + $amount;
            }
        }
        if ($share >= config('game.combat.spy.buildings')) {
            $found['buildings'] = array_filter($target->levels());
        }
        if ($share >= config('game.combat.spy.troops_away')) {
            $found['troops_away'] = $this->garrison->awayFrom($target->id);
        }

        return $found;
    }
}
