<?php

namespace App\Http\Controllers;

use App\Enums\MovementType;
use App\Enums\Unit;
use App\Game\CurrentVillage;
use App\Game\Events\EventProcessor;
use App\Game\Garrison;
use App\Game\Movements;
use App\Game\Recruitment;
use App\Game\TroopRules;
use App\Game\VillageAction;
use App\Models\Movement;
use App\Models\TribeMember;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MovementController extends Controller
{
    public function __construct(
        private readonly VillageAction $action,
        private readonly Movements $movements,
        private readonly CurrentVillage $current,
    ) {}

    public function create(Request $request, int $village, int $target, Garrison $garrison, Recruitment $recruitment, TroopRules $rules, EventProcessor $events): View
    {
        $events->processDue(now(), waitSeconds: 1);
        $village = $request->user()->villages()->findOrFail($village);
        $target = Village::with('user:id,name')->where('world_id', $village->world_id)->findOrFail($target, ['id', 'user_id', 'name', 'x', 'y']);
        abort_if($target->is($village), 404);
        $this->current->set($request, $village);

        $available = $garrison->at($village->id, $village->id);
        foreach ($recruitment->queue($village) as $order) {
            $available[$order->unit->value] = ($available[$order->unit->value] ?? 0) + $order->completedAt(now()) - $order->completed;
        }

        $distance = Movements::distance($village, $target);
        $own = $target->user_id === $request->user()->id;
        $protected = $target->user?->isProtected() ?? false;
        $types = array_filter([
            ! $own && ! $protected ? MovementType::Attack : null,
            $target->user_id !== null ? MovementType::Support : null,
        ]);

        return view('troops.send', [
            'village' => $village,
            'target' => $target,
            'distance' => $distance,
            'types' => array_values($types),
            'targetProtected' => $protected && ! $own,
            'sameTribe' => ! $own && $target->user_id !== null && TribeMember::whereIn('user_id', [$target->user_id, $request->user()->id])
                ->where('world_id', $village->world_id)->groupBy('tribe_id')->havingRaw('count(*) = 2')->exists(),
            'losesProtection' => ! $own && ! $protected && $target->user_id !== null && $request->user()->isProtected(),
            'units' => array_map(fn (Unit $unit): array => [
                'unit' => $unit,
                'available' => $available[$unit->value] ?? 0,
                'travel' => $rules->travelMs($distance, [$unit->value => 1]),
            ], Unit::cases()),
        ]);
    }

    public function store(Request $request, int $village, int $target): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['bail', 'required', 'string', Rule::enum(MovementType::class)->only([MovementType::Attack, MovementType::Support])],
            'units' => ['bail', 'required', 'array:'.implode(',', array_column(Unit::cases(), 'value'))],
            'units.*' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ]);
        $type = MovementType::from($data['type']);
        abort_unless(Village::whereKey($target)->exists(), 404);

        [$sent, $name] = $this->action->run(
            $request->user(),
            $village,
            function (Village $from, CarbonImmutable $now, Collection $villages) use ($request, $target, $type, $data): array {
                $to = $villages[$target];
                $movement = $this->movements->send($request->user(), $from, $to, $type, array_map(intval(...), $data['units']), $now);

                return [$movement->type, $to->name];
            },
            [$target],
        );

        return redirect()->to(route('village.show', $village).'#truppenbewegungen')->with('status', "{$sent->label()} unterwegs nach {$name}.");
    }

    public function recall(Request $request, int $village, int $movement): RedirectResponse
    {
        $target = Movement::where('home_village_id', $village)->whereKey($movement)->value('target_village_id');

        $this->action->run(
            $request->user(),
            $village,
            fn (Village $home, CarbonImmutable $now) => $this->movements->recall($home, $movement, $now),
            $target === null ? [] : [$target],
        );

        return redirect()->to(route('village.show', $village).'#truppenbewegungen')->with('status', 'Die Truppen kehren um.');
    }

    /** Heimschicken darf sowohl der Besitzer der Truppen als auch der Gastgeber. */
    public function withdraw(Request $request, int $village, int $location, int $home): RedirectResponse
    {
        abort_unless($village === $location || $village === $home, 404);

        $this->action->run(
            $request->user(),
            $village,
            fn (Village $own, CarbonImmutable $now, Collection $villages) => $this->movements->withdraw($villages[$location], $villages[$home], $now),
            [$location, $home],
        );

        return redirect()->route('troops.show', $village)->with('status', 'Die Truppen ziehen heim.');
    }
}
