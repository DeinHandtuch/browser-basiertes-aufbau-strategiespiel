<?php

namespace App\Social;

use App\Game\Worlds;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Ranglisten der aktuellen Welt nach der Summe der Dorfpunkte. Bei Gleichstand teilen sich
 * Spieler oder Stämme den Platz.
 */
class Ranking
{
    public function __construct(private readonly Worlds $worlds) {}

    public function players(): Builder
    {
        return DB::query()->fromSub(
            DB::table('villages')
                ->join('users', 'users.id', '=', 'villages.user_id')
                ->leftJoin('tribe_members', fn (JoinClause $join) => $join->on('tribe_members.user_id', '=', 'users.id')->on('tribe_members.world_id', '=', 'villages.world_id'))
                ->leftJoin('tribes', 'tribes.id', '=', 'tribe_members.tribe_id')
                ->where('villages.world_id', $this->worlds->id())
                ->groupBy('users.id', 'users.name', 'tribes.id', 'tribes.tag')
                ->selectRaw('users.id, users.name, tribes.id as tribe_id, tribes.tag, count(*) as villages, sum(villages.points) as points')
                ->selectRaw('rank() over (order by sum(villages.points) desc) as place'),
            'ranking',
        )->orderBy('place')->orderBy('id');
    }

    public function tribes(): Builder
    {
        return DB::query()->fromSub(
            DB::table('tribes')
                ->join('tribe_members', 'tribe_members.tribe_id', '=', 'tribes.id')
                ->leftJoin('villages', fn (JoinClause $join) => $join->on('villages.user_id', '=', 'tribe_members.user_id')->on('villages.world_id', '=', 'tribes.world_id'))
                ->where('tribes.world_id', $this->worlds->id())
                ->groupBy('tribes.id', 'tribes.name', 'tribes.tag')
                ->selectRaw('tribes.id, tribes.name, tribes.tag, count(distinct tribe_members.user_id) as members, count(villages.id) as villages')
                ->selectRaw('coalesce(sum(villages.points), 0) as points')
                ->selectRaw('rank() over (order by coalesce(sum(villages.points), 0) desc) as place'),
            'ranking',
        )->orderBy('place')->orderBy('id');
    }
}
