<?php

namespace App\Http\Middleware;

use App\Game\Worlds;
use App\Models\Village;
use App\Models\World;
use App\Models\WorldPlayer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stellt fest, in welcher Welt der Spieler gerade ist.
 */
class EnterWorld
{
    public const string KEY = 'world_id';

    public function __construct(private readonly Worlds $worlds) {}

    /** @param  string|null  $need  "required": Ohne Welt geht es zur Auswahl. */
    public function handle(Request $request, Closure $next, ?string $need = null): Response
    {
        if ($need === null) {
            $world = $request->user()?->hasVerifiedEmail() ? $this->find($request) : null;
            if ($world !== null) {
                $this->worlds->use($world);
                $request->session()->put(self::KEY, $world);
            }
            $request->attributes->set('inWorld', $world !== null);
        } elseif (! $request->attributes->get('inWorld')) {
            return redirect()->route('home');
        } elseif ($this->worlds->current()->isFinished() && ! $request->user()->villages()->exists()) {
            // Dort lässt sich kein neues Dorf mehr gründen.
            return redirect()->route('worlds.show', $this->worlds->id());
        }

        return $next($request);
    }

    private function find(Request $request): ?int
    {
        $userId = $request->user()->id;

        // Ein Link in ein eigenes Dorf wechselt in dessen Welt.
        $village = $request->route()?->parameter('village');
        if (is_string($village) && ctype_digit($village)) {
            $world = Village::whereKey($village)->where('user_id', $userId)->value('world_id');
            if ($world !== null) {
                return $world;
            }
        }

        // Die zuletzt besuchte Welt, sonst die, in der er zuletzt angefangen hat.
        $joined = WorldPlayer::where('user_id', $userId)->latest('id')->pluck('world_id');
        $visited = $request->session()->get(self::KEY);
        if ($joined->isNotEmpty()) {
            return $joined->contains($visited) ? $visited : $joined->first();
        }

        // Neue Spieler müssen nichts auswählen, solange es nur eine Welt gibt.
        $open = World::where('is_open', true)->withCount('players')->limit(2)->get();
        $only = $open->count() === 1 ? $open->first() : null;

        return $only === null || $only->isFull($only->players_count) ? null : $only->id;
    }
}
