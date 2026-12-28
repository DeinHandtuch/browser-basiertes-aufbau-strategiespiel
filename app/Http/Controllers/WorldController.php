<?php

namespace App\Http\Controllers;

use App\Enums\Building;
use App\Enums\WorldGoal;
use App\Exceptions\GameRuleException;
use App\Game\Construction;
use App\Game\Economy;
use App\Game\Victory\Standings;
use App\Game\VillageFounder;
use App\Game\Worlds;
use App\Http\Middleware\EnterWorld;
use App\Models\Tribe;
use App\Models\User;
use App\Models\Victory;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use App\Social\Ranking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Startseite mit Weltauswahl, Weltinfos und Beitritt. */
class WorldController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $joined = $user === null ? collect() : WorldPlayer::where('user_id', $user->id)->pluck('world_id');
        $worlds = World::withCount('players')->oldest('id')->get()
            // Geschlossene Welten sehen nur, die dort schon spielen.
            ->filter(fn (World $world): bool => $world->is_open || $joined->contains($world->id));

        return view('home', [
            // Spielernamen gehen nur Angemeldete etwas an.
            'victories' => $user === null ? collect() : Victory::with('user:id,name')->latest('won_at')->latest('id')->limit(config('game.victory.hall_size'))->get(),
            // Zuerst die eigenen Welten
            'worlds' => $worlds->sortBy(fn (World $world): array => [$joined->contains($world->id) ? 0 : 1, $world->id]),
            'joined' => $joined,
            'mine' => $user === null ? collect() : Village::where('user_id', $user->id)->groupBy('world_id')
                ->selectRaw('world_id, count(*) as villages, sum(points) as points')->get()->keyBy('world_id'),
        ]);
    }

    public function show(Request $request, int $world, Worlds $worlds, Ranking $ranking, Economy $economy, Construction $construction, Standings $standings): View
    {
        $world = World::withCount('players')->findOrFail($world);
        $isPlayer = $this->isPlayer($request, $world);
        abort_unless($isPlayer || $world->is_open || $world->isFinished(), 404);

        // Hier ausrechnen und nicht erst beim Anzeigen: Danach gilt wieder die Welt des Spielers.
        $front = $world->goal === WorldGoal::None || $world->isFinished() ? null : $standings->ranked($world)->first();
        $data = $worlds->run($world, fn (): array => [
            'villages' => Village::where('world_id', $world->id)->whereNotNull('user_id')->count(),
            'abandoned' => Village::where('world_id', $world->id)->whereNull('user_id')->count(),
            'tribes' => Tribe::where('world_id', $world->id)->count(),
            'topPlayers' => $ranking->players()->limit(5)->get(),
            'topTribes' => $ranking->tribes()->limit(5)->get(),
            'woodPerHour' => $economy->effectivePerHour(1),
            'maxStorage' => $economy->storageCapacity(Building::Storage->maxLevel()),
            'buildMs' => $construction->duration(Building::Woodcutter, 2, 1),
        ]);

        return view('world.show', ['world' => $world, 'isPlayer' => $isPlayer, ...$data,
            'front' => $front,
            'frontName' => $front === null ? null : ($world->tribeWins() ? Tribe::whereKey($front->id)->value('name') : User::whereKey($front->id)->value('name')),
        ]);
    }

    public function enter(Request $request, int $world, Worlds $worlds, VillageFounder $founder): RedirectResponse
    {
        $world = World::findOrFail($world);
        $isPlayer = $this->isPlayer($request, $world);
        if (! $isPlayer && ! $world->is_open) {
            throw new GameRuleException('Diese Welt nimmt keine neuen Spieler auf.');
        }

        $worlds->use($world);
        $founder->ensureVillage($request->user());
        $request->session()->put(EnterWorld::KEY, $world->id);

        return redirect()->route('game')->with('status', $isPlayer ? "Du bist jetzt in {$world->name}." : "Willkommen in {$world->name}. Dein Dorf ist gegründet.");
    }

    private function isPlayer(Request $request, World $world): bool
    {
        return WorldPlayer::where('user_id', $request->user()->id)->where('world_id', $world->id)->exists();
    }
}
