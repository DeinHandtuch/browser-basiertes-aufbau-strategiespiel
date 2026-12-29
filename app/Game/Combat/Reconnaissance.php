<?php

namespace App\Game\Combat;

use App\Enums\Resource;
use App\Game\Economy;
use App\Game\Garrison;
use App\Models\Village;

/** Was überlebende Späher aus einem Dorf berichten. */
class Reconnaissance
{
    public function __construct(private readonly Garrison $garrison) {}

    /**
     * @param  float  $share  Anteil der Späher, die überlebt haben
     * @return array{resources: array<string, int>, buildings?: array<string, int>, troops_away?: array<string, int>}
     */
    public function explore(Village $target, float $share): array
    {
        $found = ['resources' => []];
        foreach (Resource::cases() as $resource) {
            $found['resources'][$resource->value] = intdiv($target->{$resource->value}, Economy::MILLI);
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
