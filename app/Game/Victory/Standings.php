<?php

namespace App\Game\Victory;

use App\Enums\WorldGoal;
use App\Models\World;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** Wer in einer Welt wie viele Dörfer und Punkte hat, je nach Ziel Spieler oder Stämme. */
class Standings
{
    /** Beste zuerst: bei Herrschaft nach Dörfern, in der Zeitrunde nach Punkten. */
    public function ranked(World $world): Builder
    {
        $query = $world->tribeWins() ? $this->tribes($world) : $this->players($world);

        return $world->goal === WorldGoal::Round
            // Gleichstand: mehr Dörfer, dann wer früher dabei war
            ? $query->orderByDesc('points')->orderByDesc('villages')->orderBy('since')->orderBy('id')
            : $query->orderByDesc('villages')->orderBy('id');
    }

    /** Verlassene Dörfer zählen nicht mit. */
    public function playerVillages(World $world): int
    {
        return DB::table('villages')->where('world_id', $world->id)->whereNotNull('user_id')->count();
    }

    private function players(World $world): Builder
    {
        return DB::table('villages')
            ->leftJoin('world_players', fn (JoinClause $join) => $join->on('world_players.user_id', '=', 'villages.user_id')->on('world_players.world_id', '=', 'villages.world_id'))
            ->where('villages.world_id', $world->id)->whereNotNull('villages.user_id')
            ->groupBy('villages.user_id')
            ->selectRaw('villages.user_id as id, count(*) as villages, sum(villages.points) as points, min(world_players.joined_at) as since');
    }

    private function tribes(World $world): Builder
    {
        return DB::table('villages')
            ->join('tribe_members', fn (JoinClause $join) => $join->on('tribe_members.user_id', '=', 'villages.user_id')->on('tribe_members.world_id', '=', 'villages.world_id'))
            ->join('tribes', 'tribes.id', '=', 'tribe_members.tribe_id')
            ->where('villages.world_id', $world->id)
            ->groupBy('tribes.id', 'tribes.created_at')
            ->selectRaw('tribes.id as id, count(*) as villages, sum(villages.points) as points, tribes.created_at as since');
    }
}
