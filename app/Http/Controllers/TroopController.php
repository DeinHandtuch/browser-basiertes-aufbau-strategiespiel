<?php

namespace App\Http\Controllers;

use App\Enums\Resource;
use App\Enums\Unit;
use App\Exceptions\GameRuleException;
use App\Game\CurrentVillage;
use App\Game\Economy;
use App\Game\Events\EventProcessor;
use App\Game\Garrison;
use App\Game\Recruitment;
use App\Game\TroopRules;
use App\Game\VillageAction;
use App\Game\VillageView;
use App\Models\RecruitmentOrder;
use App\Models\Village;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TroopController extends Controller
{
    public function __construct(
        private readonly Recruitment $recruitment,
        private readonly Garrison $garrison,
        private readonly TroopRules $rules,
        private readonly EventProcessor $events,
        private readonly VillageView $view,
        private readonly CurrentVillage $current,
    ) {}

    public function index(Request $request): View
    {
        $this->events->processDue(now(), waitSeconds: 1);

        return $this->show($request, $this->current->get($request)->id);
    }

    public function show(Request $request, int $village): View
    {
        $this->events->processDue(now(), waitSeconds: 1);
        $village = $request->user()->villages()->with('buildings')->findOrFail($village);
        $this->current->set($request, $village);
        $now = CarbonImmutable::now();
        $queue = $this->recruitment->queue($village);

        return view('troops.show', [
            'village' => $village,
            'now' => $now,
            ...$this->view->resources($village, $now),
            'movements' => $this->view->movements($village, $now),
            'queue' => $queue,
            'recruitable' => array_map(fn (Unit $unit): array => $this->recruitRow($village, $unit, $now), Unit::cases()),
            'stationed' => $this->stationed($village, $queue->all(), $now),
            ...$this->view->population($village),
        ]);
    }

    public function recruit(Request $request, int $village, VillageAction $action): RedirectResponse
    {
        $data = $request->validate([
            'unit' => ['bail', 'required', 'string', Rule::enum(Unit::class)],
            'amount' => ['bail', 'required', 'integer', 'min:1', 'max:'.config('game.troops.max_per_order')],
        ]);
        $unit = Unit::from($data['unit']);

        $order = $action->run(
            $request->user(),
            $village,
            fn (Village $village, CarbonImmutable $now) => $this->recruitment->enqueue($village, $now, $unit, (int) $data['amount']),
        );

        return redirect()->route('troops.show', $village)->with('status', "In Ausbildung: {$order->amount} {$unit->label()}.");
    }

    /** Löst eigene Truppen auf, die gerade daheim stehen. */
    public function disband(Request $request, int $village, VillageAction $action): RedirectResponse
    {
        $data = $request->validate([
            'units' => ['bail', 'required', 'array:'.implode(',', array_column(Unit::cases(), 'value'))],
            'units.*' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Bitte bestätige, dass du die Truppen endgültig entlassen willst.']);
        $amounts = array_filter(array_map(intval(...), $data['units']));
        if ($amounts === []) {
            throw new GameRuleException('Wähle mindestens eine Einheit aus.');
        }

        $action->run($request->user(), $village, fn (Village $village) => $this->garrison->remove($village->id, $village->id, $amounts));

        return redirect()->route('troops.show', $village)->with('status', 'Entlassen: '.Format::number(array_sum($amounts)).' Truppen.');
    }

    /** @return array<string, mixed> */
    private function recruitRow(Village $village, Unit $unit, CarbonImmutable $now): array
    {
        $cost = $this->rules->cost($unit, 1);
        $affordable = min(array_map(
            fn (Resource $r): int => intdiv($village->stockAt($r, $now), $cost[$r->value] * Economy::MILLI),
            Resource::cases(),
        ));

        return [
            'unit' => $unit,
            'cost' => $cost,
            'duration' => $this->rules->trainingMs($unit, $village->level($unit->building())),
            'obstacle' => $this->recruitment->obstacle($village, $unit),
            'max' => min($affordable, $this->recruitment->room($village, $unit), config('game.troops.max_per_order')),
        ];
    }

    /**
     * Truppen im Dorf und eigene Truppen in fremden Dörfern.
     *
     * @param  array<int, RecruitmentOrder>  $queue
     * @return array{here: array<int, mixed>, away: array<int, mixed>}
     */
    private function stationed(Village $village, array $queue, CarbonImmutable $now): array
    {
        $rows = DB::table('village_units')->where('amount', '>', 0)
            ->where(fn ($q) => $q->where('village_id', $village->id)->orWhere('home_village_id', $village->id))
            ->get();
        $names = Village::with('user:id,name')->findMany($rows->pluck('village_id')->merge($rows->pluck('home_village_id'))->unique(), ['id', 'name', 'x', 'y', 'user_id'])->keyBy('id');

        $own = [];
        $groups = ['here' => [], 'away' => []];
        foreach ($rows as $row) {
            if ($row->village_id === $row->home_village_id) {
                $own[$row->unit] = $row->amount;

                continue;
            }
            [$side, $other] = $row->village_id === $village->id ? ['here', $row->home_village_id] : ['away', $row->village_id];
            $groups[$side][$other] ??= ['village' => $names[$other], 'location' => $row->village_id, 'home' => $row->home_village_id, 'units' => []];
            $groups[$side][$other]['units'][$row->unit] = $row->amount;
        }

        // Fertige Einheiten zeigen, auch wenn sie noch nicht verbucht sind.
        foreach ($queue as $order) {
            $own[$order->unit->value] = ($own[$order->unit->value] ?? 0) + $order->completedAt($now) - $order->completed;
        }

        return ['own' => array_filter($own), ...$groups];
    }
}
