<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;

/**
 * Sitzung wie bei Laravel, nur dass Abfragen von live.js sie nicht speichern.
 *
 * Sie laufen neben den Klicks des Spielers her. Würden sie speichern, könnten sie
 * Meldungen wie "Deine Händler sind unterwegs" verschlucken oder in einem zweiten
 * Tab das Dorf wechseln.
 */
class StartGameSession extends StartSession
{
    public static function isLive(Request $request): bool
    {
        return $request->isMethod('GET') && $request->headers->has('X-Live');
    }

    protected function saveSession($request): void
    {
        if (! self::isLive($request)) {
            parent::saveSession($request);
        } elseif ($this->manager->getDefaultDriver() === 'database') {
            // Wer zuschaut, bleibt angemeldet. Höchstens alle fünf Minuten schreiben.
            DB::connection(config('session.connection'))->table(config('session.table'))->where('id', $request->session()->getId())
                ->where('last_activity', '<', now()->subMinutes(5)->getTimestamp())->update(['last_activity' => now()->getTimestamp()]);
        }
    }
}
