<?php

namespace App\Http\Controllers;

use App\Game\Worlds;
use App\Models\User;
use App\Models\WorldPlayer;
use App\Social\Ranking;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RankingController extends Controller
{
    public function __construct(private readonly Ranking $ranking) {}

    public function players(Request $request): View
    {
        return view('ranking.players', $this->page($request, $this->ranking->players(), $request->user()->id));
    }

    public function tribes(Request $request): View
    {
        return view('ranking.tribes', $this->page($request, $this->ranking->tribes(), $request->user()->membership()->value('tribe_id')));
    }

    public function player(Request $request, int $user): View
    {
        $player = User::with('membership.tribe')->findOrFail($user, ['id', 'name']);

        return view('player.show', [
            'player' => $player,
            'profile' => WorldPlayer::with(WorldPlayer::IMAGE)->where('user_id', $user)->where('world_id', app(Worlds::class)->id())->first(),
            'victories' => $player->victories()->latest('won_at')->get(),
            'isBlocked' => $request->user()->hasBlocked($player),
            'rank' => $this->ranking->players()->where('id', $user)->first(),
            'villages' => $player->villages()->orderByDesc('points')->orderBy('id')->get(['id', 'name', 'x', 'y', 'points']),
            'canInvite' => $request->user()->id !== $user
                && ($request->user()->membership()->first()?->role->canManage() ?? false)
                && $player->membership?->tribe_id !== $request->user()->membership()->value('tribe_id'),
        ]);
    }

    /** @return array<string, mixed> */
    private function page(Request $request, Builder $query, ?int $ownId): array
    {
        $perPage = config('game.social.per_page');
        $input = $request->query('name');
        // Als Liste (?name[]=x) kommt das nur von manipulierten Anfragen.
        $search = is_string($input) ? mb_substr(trim($input), 0, 50) : '';
        $own = $ownId === null ? null : (clone $query)->where('id', $ownId)->first();
        $page = null;

        if ($search !== '') {
            // Platzhalter des Suchmusters wörtlich nehmen
            $query->where('name', 'like', addcslashes($search, '%_\\').'%');
        } elseif ($own !== null && ! $request->has('page')) {
            $page = 1 + intdiv((clone $query)->reorder()->where(fn (Builder $q) => $q->where('place', '<', $own->place)
                ->orWhere(fn (Builder $q) => $q->where('place', $own->place)->where('id', '<', $own->id)))->count(), $perPage);
        }

        return [
            'rows' => $query->simplePaginate($perPage, page: $page)->withQueryString(),
            'search' => $search,
            'own' => $own,
        ];
    }
}
