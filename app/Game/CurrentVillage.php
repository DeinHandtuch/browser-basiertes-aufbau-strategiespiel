<?php

namespace App\Game;

use App\Models\Village;
use Illuminate\Http\Request;

/**
 * Das Dorf, mit dem der Spieler gerade arbeitet. Er wechselt es, indem er ein
 * anderes eigenes Dorf öffnet.
 */
class CurrentVillage
{
    public function __construct(private readonly VillageFounder $founder, private readonly Worlds $worlds) {}

    public function get(Request $request): Village
    {
        // Immer den Besitz prüfen: Das Dorf kann inzwischen erobert sein.
        return $request->user()->villages()->find($request->session()->get($this->key()))
            ?? $this->founder->ensureVillage($request->user());
    }

    /** ID des zuletzt geöffneten Dorfs, ohne Abfrage und ohne Gewähr, dass es noch gehört. */
    public function rememberedId(Request $request): ?int
    {
        return $request->session()->get($this->key());
    }

    public function set(Request $request, Village $village): void
    {
        $request->session()->put($this->key(), $village->id);
    }

    /** In jeder Welt für sich gemerkt. */
    private function key(): string
    {
        return "village_id.{$this->worlds->id()}";
    }
}
