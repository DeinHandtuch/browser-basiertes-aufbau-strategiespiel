<?php

namespace App\Http\Controllers;

use App\Enums\Perspective;
use App\Game\VillageFounder;
use App\Game\Worlds;
use App\Http\Middleware\EnterWorld;
use App\Models\ReportRecipient;
use App\Models\World;
use App\Models\WorldPlayer;
use App\Social\Tribes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Nach dem Verlust des letzten Dorfs: neu anfangen oder die Welt verlassen. */
class DefeatController extends Controller
{
    public function __construct(private readonly Worlds $worlds, private readonly VillageFounder $founder) {}

    public function show(Request $request, int $world): View|RedirectResponse
    {
        $user = $request->user();
        $world = $this->enter($request, $world);
        if ($world->isFinished() || $user->villages()->exists()) {
            return redirect()->route('worlds.show', $world->id);
        }

        return view('world.defeat', [
            'world' => $world,
            'tribe' => $user->membership()->with('tribe')->first()?->tribe,
            // Der Bericht hält fest, wer es war. Alte Berichte sind irgendwann weg.
            'last' => ReportRecipient::with('report')->where('user_id', $user->id)->where('perspective', Perspective::Defender)
                ->whereHas('report', fn ($query) => $query->where('world_id', $world->id)->whereRaw("json_value(data, '$.conquered') = 1"))
                ->latest('report_id')->first()?->report,
        ]);
    }

    public function restart(Request $request, int $world): RedirectResponse
    {
        $world = $this->enter($request, $world);
        $this->founder->ensureVillage($request->user(), restart: true);
        $request->session()->put(EnterWorld::KEY, $world->id);

        return redirect()->route('game')->with('status', 'Dein neues Dorf ist gegründet. Viel Erfolg!');
    }

    public function leave(Request $request, int $world, Tribes $tribes): RedirectResponse
    {
        $world = $this->enter($request, $world);
        $this->founder->leaveWorld($request->user(), $tribes);
        $request->session()->forget(EnterWorld::KEY);

        return redirect()->route('home')->with('status', "Du hast {$world->name} verlassen.");
    }

    /** Nur für Spieler dieser Welt. */
    private function enter(Request $request, int $id): World
    {
        $world = World::findOrFail($id);
        abort_unless(WorldPlayer::where('user_id', $request->user()->id)->where('world_id', $id)->exists(), 404);
        $this->worlds->use($world);

        return $world;
    }
}
