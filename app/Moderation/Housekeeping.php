<?php

namespace App\Moderation;

use Illuminate\Support\Facades\DB;

/** Löscht, was niemand mehr braucht. Läuft stündlich im Worker. */
class Housekeeping
{
    private const int BATCH = 5000;

    public function __construct(private readonly VisitorLog $visitors) {}

    public function run(): void
    {
        DB::table('player_logins')->where('day', '<', now()->subDays(config('game.moderation.login_days'))->toDateString())->limit(self::BATCH)->delete();

        $this->visitors->prune();

        // Gescheiterte Ereignisse bleiben, die prüft die Spielleitung.
        $before = now()->subDays(config('game.moderation.keep_finished_days'));
        DB::table('game_events')->whereIn('status', ['done', 'cancelled'])->where('due_at', '<', $before)->limit(self::BATCH)->delete();
        DB::table('movements')->whereIn('status', ['done', 'cancelled'])->where('arrives_at', '<', $before)->limit(self::BATCH)->delete();
        DB::table('trade_transports')->whereIn('status', ['done', 'cancelled'])->where('returns_at', '<', $before)->limit(self::BATCH)->delete();

        // Berichte, die alle Empfänger gelöscht haben
        DB::table('report_recipients')->whereNotNull('deleted_at')->limit(self::BATCH)->delete();
        DB::table('reports')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('report_recipients')
            ->whereColumn('report_recipients.report_id', 'reports.id'))->limit(self::BATCH)->delete();
    }
}
