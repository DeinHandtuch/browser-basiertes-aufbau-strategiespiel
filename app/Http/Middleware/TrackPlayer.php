<?php

namespace App\Http\Middleware;

use App\Moderation\LoginTracker;
use App\Moderation\Sanctions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Wirft gesperrte Spieler hinaus und merkt sich die letzte Aktivität.
 */
class TrackPlayer
{
    public function __construct(private readonly LoginTracker $logins) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->isBanned()) {
            $until = Sanctions::isForever($user->banned_until)
                ? 'dauerhaft'
                : 'bis '.$user->banned_until->timezone(config('game.world.display_timezone'))->format('d.m.Y, H:i').' Uhr';
            $reason = $user->ban_reason === null ? '' : " Grund: {$user->ban_reason}";

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => "Dieses Konto ist {$until} gesperrt.{$reason}"]);
        }

        // Höchstens alle fünf Minuten schreiben, um die Datenbank zu schonen.
        // Eine offene Seite, die von selbst nachfragt, ist noch kein aktiver Spieler.
        if (! $request->routeIs('live') && ($user->last_active_at === null || $user->last_active_at->lt(now()->subMinutes(5)))) {
            $user->newQuery()->whereKey($user->getKey())->toBase()->update(['last_active_at' => now()]);
            $this->logins->record($user, $request);
        }

        return $next($request);
    }
}
