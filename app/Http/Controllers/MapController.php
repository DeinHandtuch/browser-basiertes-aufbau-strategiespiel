<?php

namespace App\Http\Controllers;

use App\Game\CurrentVillage;
use App\Game\WorldMap;
use App\Game\Worlds;
use App\Models\TribeMember;
use App\Models\User;
use App\Models\Village;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MapController extends Controller
{
    /** Felder links und rechts der Mitte. Auf dem Handy blendet das CSS die äußeren zwei aus. */
    private const int RADIUS = 6;

    public function __construct(private readonly CurrentVillage $current, private readonly Worlds $worlds) {}

    /** Zeigt den Ausschnitt auch ohne JavaScript. Verschieben und Nachladen übernimmt public/js/map.js. */
    public function index(Request $request): View
    {
        $home = $this->current->get($request);
        [$x, $y] = $this->position($request, $home);
        $kind = $this->kinds($request->user());

        // Für die Weltkarte alle Dörfer, als ein einziger Pfad je Art.
        $dots = ['abandoned' => '', 'foreign' => '', 'ally' => '', 'own' => ''];
        $all = DB::table('villages')->where('world_id', $this->worlds->id())->orderBy('id')->get(['user_id', 'x', 'y']);
        foreach ($all as $village) {
            $dots[$kind($village->user_id)] .= "M{$village->x} {$village->y}h0";
        }

        $nearby = $this->around($x, $y);

        return view('map.index', [
            'x' => $x,
            'y' => $y,
            'max' => config('game.world.size') - 1,
            'home' => $home,
            'columns' => range($x - self::RADIUS, $x + self::RADIUS),
            'rows' => range($y - self::RADIUS, $y + self::RADIUS),
            'edge' => self::RADIUS - 2,
            'fields' => $nearby->keyBy(fn (Village $v): string => "{$v->x}|{$v->y}"),
            'kind' => $kind,
            'dots' => array_filter($dots),
            'total' => $all->count(),
            'settled' => $this->settledArea($all),
            'nearby' => $this->byDistance($nearby, $home),
        ]);
    }

    /** Alle Dörfer der Welt für die verschiebbare Karte: ID, x, y, Art, Name, Größe der Burg. */
    public function villages(Request $request): JsonResponse
    {
        $kind = $this->kinds($request->user());

        return response()->json(DB::table('villages')->where('world_id', $this->worlds->id())->orderBy('id')
            ->get(['id', 'user_id', 'x', 'y', 'name', 'points'])
            ->map(fn (object $v): array => [$v->id, $v->x, $v->y, $kind($v->user_id), $v->name, WorldMap::stage($v->points)]));
    }

    /** Die Liste unter der Karte, wird nach dem Verschieben nachgeladen. */
    public function nearby(Request $request): View
    {
        $home = $this->current->get($request);
        [$x, $y] = $this->position($request, $home);

        return view('map.nearby', ['home' => $home, 'nearby' => $this->byDistance($this->around($x, $y), $home)]);
    }

    public function village(Request $request, int $village): View
    {
        $home = $this->current->get($request);
        // Nur öffentliche Angaben laden: Rohstoffe und Gebäude bleiben geheim.
        $village = Village::with('user:id,name')->where('world_id', $this->worlds->id())
            ->findOrFail($village, ['id', 'user_id', 'name', 'x', 'y', 'points']);

        return view('map.village', [
            'village' => $village,
            'owner' => $village->user,
            'home' => $home,
            'own' => $village->user_id === $request->user()->id,
            'distance' => $village->is($home) ? null : WorldMap::distance($home->x, $home->y, $village->x, $village->y),
            'otherVillages' => $village->user instanceof User
                ? $village->user->villages()->whereKeyNot($village->id)->orderBy('name')->get(['id', 'name', 'x', 'y'])
                : collect(),
        ]);
    }

    /** @return Collection<int, Village> */
    private function around(int $x, int $y): Collection
    {
        return Village::with('user:id,name')->where('world_id', $this->worlds->id())
            ->whereBetween('x', [$x - self::RADIUS, $x + self::RADIUS])
            ->whereBetween('y', [$y - self::RADIUS, $y + self::RADIUS])
            ->get(['id', 'user_id', 'name', 'x', 'y', 'points']);
    }

    /**
     * @param  Collection<int, Village>  $villages
     * @return Collection<int, array{village: Village, distance: float}>
     */
    private function byDistance(Collection $villages, Village $home): Collection
    {
        return $villages->toBase()
            ->map(fn (Village $v): array => ['village' => $v, 'distance' => WorldMap::distance($home->x, $home->y, $v->x, $v->y)])
            ->sortBy('distance');
    }

    /** @return Closure(?int): string wem ein Dorf gehört, aus Sicht des Spielers */
    private function kinds(User $user): Closure
    {
        $tribeId = $user->membership()->value('tribe_id');
        $allies = $tribeId === null ? [] : TribeMember::where('tribe_id', $tribeId)->pluck('user_id', 'user_id')->all();

        return fn (?int $owner): string => match (true) {
            $owner === null => 'abandoned',
            $owner === $user->id => 'own',
            isset($allies[$owner]) => 'ally',
            default => 'foreign',
        };
    }

    /**
     * Kleinstes Quadrat um alle Dörfer, mit etwas Rand.
     *
     * @param  Collection<int, object>  $villages
     * @return array{int, int, int} links, oben, Kantenlänge
     */
    private function settledArea(Collection $villages): array
    {
        $size = config('game.world.size');
        [$left, $right, $top, $bottom] = [$villages->min('x'), $villages->max('x'), $villages->min('y'), $villages->max('y')];
        $side = min($size, max($right - $left, $bottom - $top) + 11);
        $start = fn (int $from, int $to): int => max(0, min($size - $side, intdiv($from + $to - $side, 2)));

        return [$start($left, $right), $start($top, $bottom), $side];
    }

    /** @return array{int, int} */
    private function position(Request $request, Village $home): array
    {
        return [$this->coordinate($request->query('x'), $home->x), $this->coordinate($request->query('y'), $home->y)];
    }

    /** Unsinnige Eingaben führen zum eigenen Dorf, zu große an den Kartenrand. */
    private function coordinate(mixed $value, int $default): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT);

        return $number === false ? $default : min(config('game.world.size') - 1, max(0, $number));
    }
}
