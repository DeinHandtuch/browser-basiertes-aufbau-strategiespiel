<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WorldGoal;
use App\Exceptions\GameRuleException;
use App\Game\Events\EventProcessor;
use App\Game\Victory\Goals;
use App\Game\VillageFounder;
use App\Game\WorldDeletion;
use App\Game\Worlds;
use App\Game\WorldSettings;
use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Announcement;
use App\Models\Village;
use App\Models\World;
use App\Support\Format;
use App\Support\Rules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Welten anlegen und einstellen, nur für Admins. */
class WorldController extends Controller
{
    public function index(): View
    {
        return view('admin.worlds', [
            'worlds' => World::withCount('players')->with('victory.user:id,name')->oldest('id')->get(),
            'abandoned' => Village::whereNull('user_id')->groupBy('world_id')->selectRaw('world_id, count(*) as total')->pluck('total', 'world_id'),
        ]);
    }

    public function store(Request $request, Worlds $worlds, VillageFounder $founder, Goals $goals): RedirectResponse
    {
        $data = $request->validate($this->rules(null, 'nullable'), attributes: $this->names());

        $goal = $this->goalFrom($request, allowNone: true);

        $world = DB::transaction(function () use ($data, $goal, $request, $goals): World {
            $world = World::forceCreate([...$data, ...$goal, 'is_open' => $request->boolean('is_open')]);
            $goals->start($world);

            return $world;
        });
        AdminAction::log($request->user(), 'world', null, "{$world->name} angelegt, Geschwindigkeit ".Format::factor($world->speed).", Ziel {$world->goal->label()}");
        // Gleich besiedeln, damit die ersten Spieler nicht auf den Worker warten.
        $worlds->run($world, fn (): int => $founder->replenishAbandoned());

        return redirect()->route('admin.worlds')->with('status', "{$world->name} ist angelegt.");
    }

    public function update(Request $request, int $world, WorldSettings $settings): RedirectResponse
    {
        $world = World::findOrFail($world);
        $data = $request->validate($this->rules($world, 'required'), attributes: $this->names());

        $world = $settings->update($world->id, [...$data, 'is_open' => $request->boolean('is_open')]);
        if ($world->wasChanged()) {
            AdminAction::log($request->user(), 'world', null, "{$world->name}: Geschwindigkeit ".Format::factor($world->speed).'x, Truppen '.Format::factor($world->troop_speed).'x, Zustimmung '.Format::factor($world->loyalty_per_hour).' je Std., Anfängerschutz '.Format::factor($world->protection_hours).' Std., Wachstum '.Format::factor($world->abandoned_speed).", Barbaren je Spieler {$world->abandoned_per_player}, Limit ".($world->max_players ?? 'keins').', '.($world->is_open ? 'offen' : 'geschlossen'));
        }

        return redirect()->route('admin.worlds')->with('status', "{$world->name} ist gespeichert.");
    }

    /** Gibt einer laufenden Welt ohne Ziel nachträglich eines und sagt es allen. */
    public function goal(Request $request, int $world, Goals $goals, EventProcessor $events): RedirectResponse
    {
        World::findOrFail($world);
        $goal = $this->goalFrom($request, allowNone: false);

        $events->processDue(now());
        $world = $events->paused(fn (): World => DB::transaction(function () use ($request, $world, $goal, $goals): World {
            $world = $goals->set($world, $goal);
            Announcement::forceCreate([
                'user_id' => $request->user()->id,
                'subject' => "{$world->name} hat jetzt ein Siegziel",
                'body' => "Ab sofort lässt sich {$world->name} gewinnen. Ziel: {$world->goal->label()}. {$world->goal->summary()} Die genauen Regeln stehen in den Infos zur Welt.",
            ]);
            AdminAction::log($request->user(), 'world', null, "{$world->name}: Ziel {$world->goal->label()}");

            return $world;
        }));

        return redirect()->route('admin.worlds')->with('status', "{$world->name} hat jetzt ein Ziel.");
    }

    /** @return array<string, mixed> Spalten der Welt */
    private function goalFrom(Request $request, bool $allowNone): array
    {
        $number = fn (string $goal, string ...$rules): array => ['bail', 'exclude_unless:goal,'.$goal, 'required', ...$rules];
        $dominance = fn (string $goal, string $minHold, string $maxHold): array => [
            "{$goal}_percent" => $number($goal, 'integer', 'min:1', 'max:100'),
            "{$goal}_hold" => $number($goal, 'numeric', 'decimal:0,2', "min:{$minHold}", "max:{$maxHold}"),
            "{$goal}_min_days" => $number($goal, 'numeric', 'decimal:0,2', 'min:0', 'max:3650'),
            "{$goal}_min_villages" => $number($goal, 'integer', 'min:1', 'max:100000'),
        ];
        $names = ['percent' => 'Anteil', 'hold' => 'Haltezeit', 'min_days' => 'Mindestalter', 'min_villages' => 'Mindestzahl an Dörfern'];

        $data = $request->validate([
            'goal' => ['bail', 'required', 'string', Rule::enum(WorldGoal::class)->except($allowNone ? [] : [WorldGoal::None])],
            ...$dominance('tribe', '0.01', '365'),
            ...$dominance('player', '0.1', '8760'),
            'round_days' => $number('round', 'numeric', 'decimal:0,2', 'min:0.01', 'max:3650'),
            'round_winner' => $number('round', 'string', 'in:player,tribe'),
        ], attributes: [
            'goal' => 'Siegziel', 'round_days' => 'Dauer', 'round_winner' => 'Sieger',
            ...collect($names)->flatMap(fn (string $label, string $key): array => ["tribe_{$key}" => $label, "player_{$key}" => $label])->all(),
        ]);

        $goal = WorldGoal::from($data['goal']);
        $after = fn (string $days) => now()->addSeconds((int) round((float) $days * 86_400));

        return ['goal' => $goal, ...match ($goal) {
            WorldGoal::None => [],
            WorldGoal::Round => ['goal_winner' => $data['round_winner'], 'goal_starts_at' => now(), 'goal_ends_at' => $after($data['round_days'])],
            default => [
                'goal_percent' => (int) $data["{$goal->value}_percent"],
                // Bei Stämmen steht im Formular die Zahl der Tage.
                'goal_hold_hours' => (float) $data["{$goal->value}_hold"] * ($goal === WorldGoal::Tribe ? 24 : 1),
                'goal_starts_at' => $after($data["{$goal->value}_min_days"]),
                'goal_min_villages' => (int) $data["{$goal->value}_min_villages"],
            ],
        }];
    }

    /** Lässt sich nicht rückgängig machen, deshalb muss der Name abgetippt werden. */
    public function destroy(Request $request, int $world, WorldDeletion $deletion): RedirectResponse
    {
        $world = World::findOrFail($world);
        if ($request->input('confirm') !== $world->name) {
            throw new GameRuleException("Zum Löschen musst du den Namen der Welt genau eintippen: {$world->name}");
        }

        $players = $deletion->delete($world->id);
        AdminAction::log($request->user(), 'world', null, "{$world->name} gelöscht, {$players} Spieler");

        return redirect()->route('admin.worlds')->with('status', "{$world->name} ist gelöscht.");
    }

    /**
     * @param  string  $pace  "nullable": Leere Felder bekommen den üblichen Wert.
     * @return array<string, list<mixed>>
     */
    private function rules(?World $world, string $pace): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'min:3', 'max:30', Rules::plainName(), Rule::unique('worlds')->ignore($world)],
            'speed' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0.1', 'max:5000'],
            'troop_speed' => ['bail', $pace, 'numeric', 'decimal:0,2', 'min:0.1', 'max:5000'],
            'loyalty_per_hour' => ['bail', $pace, 'numeric', 'decimal:0,2', 'min:0', 'max:10000'],
            'protection_hours' => ['bail', $pace, 'numeric', 'decimal:0,2', 'min:0', 'max:8760'],
            'abandoned_speed' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'abandoned_per_player' => ['bail', $pace, 'integer', 'min:0', 'max:100'],
            'max_players' => ['bail', 'nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** @return array<string, string> */
    private function names(): array
    {
        return ['name' => 'Name', 'speed' => 'Geschwindigkeit', 'troop_speed' => 'Truppentempo', 'loyalty_per_hour' => 'Zustimmung je Stunde', 'protection_hours' => 'Anfängerschutz', 'abandoned_speed' => 'Wachstum', 'abandoned_per_player' => 'Barbarendörfer je Spieler', 'max_players' => 'Spielerlimit'];
    }
}
