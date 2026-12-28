<?php

namespace App\Http\Controllers;

use App\Enums\Building;
use App\Enums\Unit;
use App\Game\Combat\Simulator;
use App\Game\CurrentVillage;
use App\Game\Garrison;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Rechnet Angriffe durch, ohne etwas im Spiel zu verändern. */
class SimulatorController extends Controller
{
    private const int MAX_AMOUNT = 10_000_000;

    public function __invoke(Request $request, Simulator $simulator, CurrentVillage $current, Garrison $garrison): View
    {
        $attackers = $this->amounts($request->query('a'));
        $defenders = $this->amounts($request->query('d'));
        $wall = $this->number($request->query('wall'), Building::Wall->maxLevel());
        $village = $current->get($request);

        return view('simulator', [
            'village' => $village,
            'attackers' => $attackers,
            'defenders' => $defenders,
            'wall' => $wall,
            'available' => $garrison->at($village->id, $village->id),
            'result' => $attackers || $defenders || $wall ? $simulator->run($attackers, $defenders, $wall) : null,
        ]);
    }

    /** @return array<string, int> nur bekannte Einheiten mit mindestens einer */
    private function amounts(mixed $input): array
    {
        $amounts = [];
        foreach (Unit::cases() as $unit) {
            $amounts[$unit->value] = $this->number(is_array($input) ? ($input[$unit->value] ?? null) : null, self::MAX_AMOUNT);
        }

        return array_filter($amounts);
    }

    /** Unsinnige Eingaben zählen als 0, zu große als das Höchste. */
    private function number(mixed $value, int $max): int
    {
        $number = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        return $number === false ? 0 : max(0, min($max, $number));
    }
}
