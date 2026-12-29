<?php

namespace App\Http\Controllers;

use App\Enums\Building;
use App\Enums\Resource;
use App\Game\BuildingInfo;
use App\Game\BuildQueue;
use App\Game\Construction;
use App\Game\CurrentVillage;
use App\Game\Economy;
use App\Game\Events\EventProcessor;
use App\Game\Recruitment;
use App\Game\VillageAction;
use App\Game\VillageView;
use App\Models\BuildOrder;
use App\Models\RecruitmentOrder;
use App\Models\Village;
use App\Support\Daylight;
use App\Support\Rules;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class VillageController extends Controller
{
    public function __construct(
        private readonly Economy $economy,
        private readonly Construction $construction,
        private readonly BuildQueue $queue,
        private readonly EventProcessor $events,
        private readonly VillageView $view,
        private readonly CurrentVillage $current,
        private readonly Recruitment $recruitment,
    ) {}

    public function index(Request $request): View
    {
        // Zuerst nachholen: Das aktuelle Dorf könnte gerade erobert werden.
        $this->events->processDue(now(), waitSeconds: 1);

        return $this->show($request, $this->current->get($request)->id);
    }

    /** Alle eigenen Dörfer dieser Welt. */
    public function overview(Request $request): View
    {
        $this->events->processDue(now(), waitSeconds: 1);
        $current = $this->current->get($request);

        return view('village.overview', [
            'current' => $current,
            'rows' => $this->view->overview($request->user()->villages()->with('buildings')->orderBy('name')->orderBy('id')->get(), CarbonImmutable::now()),
        ]);
    }

    public function rename(Request $request, int $village, VillageAction $action): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['bail', 'required', 'string', 'min:3', 'max:40', Rules::plainName()],
        ], attributes: ['name' => 'Dorfname']);

        $action->run($request->user(), $village, function (Village $village) use ($data): void {
            $village->name = $data['name'];
        });

        return redirect()->route('village.show', $village)->with('status', 'Dein Dorf hat einen neuen Namen.');
    }

    public function show(Request $request, int $village): View
    {
        $village = $this->open($request, $village);
        $now = CarbonImmutable::now();
        $queue = $village->buildQueue();
        $free = $this->queue->freePopulation($village, $queue);

        return view('village.show', [
            'user' => $request->user(),
            'village' => $village,
            'loyalty' => $village->loyaltyAt($now),
            'daylight' => $request->user()->wantsDayAndNight() ? Daylight::at($now) : Daylight::always(),
            'now' => $now,
            ...$this->view->resources($village, $now),
            ...$this->view->population($village),
            'movements' => $this->view->movements($village, $now),
            'troops' => $this->view->troops($village, $now),
            // Je Gebäude die Ausbildung, die gerade an der Reihe ist
            'training' => $this->recruitment->queue($village)->reverse()->keyBy(fn (RecruitmentOrder $order): string => $order->unit->building()->value),
            'protectedUntil' => $request->user()->protectedUntil(),
            'queue' => $queue,
            'queueSize' => $this->queue->slots($village),
            'buildings' => array_map(fn (Building $b): array => $this->row($village, $b, $queue, $free, $now), Building::cases()),
        ]);
    }

    /** Alles über ein einzelnes Gebäude. */
    public function building(Request $request, int $village, Building $building, BuildingInfo $info): View
    {
        $village = $this->open($request, $village);
        $now = CarbonImmutable::now();
        $queue = $village->buildQueue();
        $free = $this->queue->freePopulation($village, $queue);
        $row = $this->row($village, $building, $queue, $free, $now);
        $training = $this->recruitment->queue($village);

        return view('village.building', [
            'village' => $village,
            'now' => $now,
            ...$this->view->resources($village, $now),
            ...$this->view->population($village),
            'row' => $row,
            // Gebaut wird nur im Hauptgebäude, dort steht deshalb alles.
            ...($building === Building::Headquarters ? [
                'queue' => $queue,
                'queueSize' => $this->queue->slots($village),
                'refundPercent' => config('game.construction.refund_percent'),
                // Voll ausgebaute Gebäude brauchen hier keinen Platz mehr.
                'buildings' => array_map(
                    fn (Building $b): array => $this->row($village, $b, $queue, $free, $now),
                    array_filter(Building::cases(), fn (Building $b): bool => $village->level($b) < $b->maxLevel()),
                ),
                'complete' => array_filter(Building::cases(), fn (Building $b): bool => $village->level($b) >= $b->maxLevel()),
            ] : []),
            'recruitable' => $building->trainsUnits() ? $this->recruitment->options($village, $building, $training, $now) : [],
            'training' => $training->filter(fn (RecruitmentOrder $order): bool => $order->unit->building() === $building),
            'orders' => $queue->where('building', $building),
            'effects' => $info->effects($building, $row['level'], $row['next']),
            'requirements' => $info->requirements($building, $village->levels()),
            'unlocks' => $info->unlocks($building),
            'steps' => $info->steps($building, $row['next'], $village->plannedLevels($queue)[Building::Headquarters->value]),
        ]);
    }

    /** Lädt ein eigenes Dorf auf dem neuesten Stand. */
    private function open(Request $request, int $village): Village
    {
        // Rückstände nachholen, damit die Seite auch ohne Worker stimmt.
        $this->events->processDue(now(), waitSeconds: 1);

        // 404 statt 403, damit niemand fremde Dörfer durchprobieren kann.
        $village = $request->user()->villages()->with('buildings')->findOrFail($village);

        $this->current->set($request, $village);

        return $village;
    }

    /**
     * @param  Collection<int, BuildOrder>  $queue
     * @return array<string, mixed>
     */
    private function row(Village $village, Building $building, Collection $queue, int $free, CarbonImmutable $now): array
    {
        $levels = $village->plannedLevels($queue);
        $next = $levels[$building->value] + 1;
        $row = [
            'building' => $building,
            'level' => $village->level($building),
            'next' => $next,
            'obstacle' => $this->queue->obstacle($village, $building, $queue, $free),
            'cost' => null,
        ];

        if ($next > $building->maxLevel()) {
            return $row;
        }

        $cost = $this->construction->cost($building, $next);
        $waits = [];
        foreach (Resource::cases() as $resource) {
            $waits[] = $this->economy->msUntil(
                $village->stockAt($resource, $now),
                $cost[$resource->value] * Economy::MILLI,
                $village->level($resource->producer()),
            );
        }

        return [
            ...$row,
            'cost' => $cost,
            'population' => $this->construction->population($building, $next) - $this->construction->population($building, $next - 1),
            'duration' => $this->construction->duration($building, $next, $levels[Building::Headquarters->value]),
            // Null: Ein Rohstoff wird gar nicht produziert.
            'wait' => in_array(null, $waits, true) ? null : max($waits),
        ];
    }
}
