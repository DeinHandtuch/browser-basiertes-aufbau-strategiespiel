<?php

namespace App\Moderation;

use App\Enums\FlagStatus;
use App\Models\MultiAccountFlag;
use Illuminate\Support\Facades\DB;

/** Sucht Kontenpaare mit gemeinsamem Anschluss und bewertet die Hinweise. */
class MultiAccountDetector
{
    /** @return int Anzahl der auffälligen Paare */
    public function run(): int
    {
        $rules = config('game.moderation');
        $found = 0;

        foreach ($this->sharedNetworks($rules['max_shared_players']) as $pair) {
            [$fromA, $fromB] = $this->deliveries($pair->a, $pair->b);
            $total = $fromA + $fromB;
            $oneSided = $total >= $rules['one_sided_min'] && max($fromA, $fromB) * 100 >= $total * $rules['one_sided_percent'];

            $score = min($rules['max_days'], $pair->days) * $rules['points_same_network']
                + min($rules['max_days'], $pair->browser_days) * $rules['points_same_browser']
                + ($oneSided ? $rules['points_one_sided'] : 0);

            if ($score < $rules['flag_score']) {
                continue;
            }
            $found++;
            $flag = MultiAccountFlag::where('user_a_id', $pair->a)->where('user_b_id', $pair->b)->first() ?? new MultiAccountFlag;
            // Eine Entscheidung der Spielleitung bleibt stehen.
            if (! $flag->exists || $flag->status === FlagStatus::Open) {
                $flag->forceFill([
                    'user_a_id' => $pair->a, 'user_b_id' => $pair->b, 'score' => $score, 'status' => FlagStatus::Open,
                    'evidence' => ['days' => (int) $pair->days, 'browser_days' => (int) $pair->browser_days, 'from_a' => $fromA, 'from_b' => $fromB],
                ])->save();
            }
        }

        return $found;
    }

    /** @return list<object{a: int, b: int, days: int, browser_days: int}> */
    private function sharedNetworks(int $maxPlayers): array
    {
        return DB::select(
            'select a.user_id as a, b.user_id as b,
                    count(distinct a.day) as days,
                    count(distinct case when a.agent_hash = b.agent_hash then a.day end) as browser_days
             from player_logins a
             join player_logins b on b.day = a.day and b.ip_hash = a.ip_hash and b.user_id > a.user_id
             left join (
                select day, ip_hash from player_logins group by day, ip_hash having count(distinct user_id) > ?
             ) crowded on crowded.day = a.day and crowded.ip_hash = a.ip_hash
             where crowded.day is null
             group by a.user_id, b.user_id',
            [$maxPlayers],
        );
    }

    /** @return array{int, int} gelieferte Rohstoffe von A nach B und von B nach A */
    private function deliveries(int $a, int $b): array
    {
        $sum = fn (int $from, int $to): int => (int) DB::table('trade_transports')
            ->join('villages as origin', 'origin.id', '=', 'trade_transports.origin_village_id')
            ->join('villages as target', 'target.id', '=', 'trade_transports.target_village_id')
            ->where('origin.user_id', $from)->where('target.user_id', $to)
            ->sum(DB::raw('trade_transports.wood + trade_transports.clay + trade_transports.iron'));

        return [$sum($a, $b), $sum($b, $a)];
    }
}
