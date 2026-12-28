<?php

namespace App\Http\Controllers;

use App\Enums\Building;
use App\Game\BuildQueue;
use App\Game\Events\EventProcessor;
use App\Game\VillageAction;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ConstructionController extends Controller
{
    public function __construct(
        private readonly VillageAction $action,
        private readonly BuildQueue $queue,
    ) {}

    public function store(Request $request, int $village): RedirectResponse
    {
        $data = $request->validate([
            'building' => ['bail', 'required', 'string', Rule::enum(Building::class)],
            'level' => ['required', 'integer'],
        ]);
        $building = Building::from($data['building']);

        $order = $this->action->run(
            $request->user(),
            $village,
            fn (Village $village, CarbonImmutable $now) => $this->queue->enqueue($village, $now, $building, (int) $data['level']),
        );

        return redirect()->route('village.building', [$village, Building::Headquarters])
            ->with('status', "Auftrag erteilt: {$building->label()}, Stufe {$order->target_level}.");
    }

    public function finish(Request $request, int $village, int $order, EventProcessor $events): RedirectResponse
    {
        $finished = $this->action->run(
            $request->user(),
            $village,
            fn (Village $village, CarbonImmutable $now) => $this->queue->finishNow($village, $now, $order),
        );
        $events->processDue(now());

        return back()->with('status', "Fertig: {$finished->building->label()}, Stufe {$finished->target_level}.");
    }

    public function cancel(Request $request, int $village, int $order): RedirectResponse
    {
        $cancelled = $this->action->run(
            $request->user(),
            $village,
            fn (Village $village) => $this->queue->cancel($village, $order),
        );

        return redirect()->route('village.building', [$village, Building::Headquarters])
            ->with('status', "Auftrag abgebrochen: {$cancelled->building->label()}, Stufe {$cancelled->target_level}.");
    }
}
