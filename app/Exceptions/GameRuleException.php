<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Eine Aktion verstößt gegen die Spielregeln. Die Meldung sieht der Spieler.
 */
class GameRuleException extends RuntimeException
{
    /** Gehört zum normalen Spiel und nicht ins Fehlerlog. */
    public function report(): bool
    {
        return true;
    }

    public function render(): RedirectResponse
    {
        return back()->withInput()->withErrors(['game' => $this->getMessage()]);
    }
}
