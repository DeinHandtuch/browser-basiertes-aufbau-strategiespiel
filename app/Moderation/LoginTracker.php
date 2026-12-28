<?php

namespace App\Moderation;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Merkt sich je Tag, von welchem Anschluss und mit welchem Browser jemand
 * spielt. Die Fingerabdrücke dienen dem Erkennen von Mehrfachkonten, Adresse
 * und Browserkennung selbst sehen nur Admins.
 */
class LoginTracker
{
    public function record(User $user, Request $request): void
    {
        DB::table('player_logins')->upsert([
            'user_id' => $user->id,
            'day' => now()->toDateString(),
            'ip_hash' => $this->hash($this->network((string) $request->ip())),
            'agent_hash' => $this->hash((string) $request->userAgent()),
            'ip' => $request->ip(),
            'agent' => mb_substr(mb_scrub((string) $request->userAgent()), 0, 500),
            'seen_at' => now(),
        ], ['user_id', 'day', 'ip_hash', 'agent_hash'], ['ip', 'seen_at']);
    }

    /** Bei IPv6 wechselt der hintere Teil ständig, der Anschluss steckt in den ersten 64 Bit. */
    public function network(string $ip): string
    {
        $binary = @inet_pton($ip);

        return $binary !== false && strlen($binary) === 16 ? bin2hex(substr($binary, 0, 8)) : $ip;
    }

    public function hash(string $value): string
    {
        // Mit geheimem Schlüssel, sonst ließen sich alle IP-Adressen durchprobieren.
        return substr(hash_hmac('sha256', $value, config('app.key')), 0, 32);
    }
}
