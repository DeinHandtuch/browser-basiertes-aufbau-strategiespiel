<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Der Spieler hat sein letztes Dorf in dieser Welt verloren und muss erst
 * entscheiden, ob er von vorne beginnt oder die Welt verlässt.
 */
class DefeatedException extends RuntimeException
{
    public function __construct(private readonly int $worldId)
    {
        parent::__construct('Kein Dorf mehr in dieser Welt.');
    }

    /** Gehört zum normalen Spiel und nicht ins Fehlerlog. */
    public function report(): bool
    {
        return true;
    }

    public function render(): RedirectResponse
    {
        return redirect()->route('defeat', $this->worldId);
    }
}
