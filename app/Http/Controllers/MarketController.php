<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\Resource;
use App\Game\CurrentVillage;
use App\Game\Events\EventProcessor;
use App\Game\Trade\Market;
use App\Game\VillageAction;
use App\Game\VillageView;
use App\Game\Worlds;
use App\Models\MarketOffer;
use App\Models\TradeTransport;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MarketController extends Controller
{
    public function __construct(
        private readonly Market $market,
        private readonly VillageAction $action,
        private readonly CurrentVillage $current,
        private readonly EventProcessor $events,
        private readonly VillageView $view,
        private readonly Worlds $worlds,
    ) {}

    public function index(Request $request): View
    {
        $this->events->processDue(now(), waitSeconds: 1);

        return $this->show($request, $this->current->get($request)->id);
    }

    public function show(Request $request, int $village): View
    {
        $this->events->processDue(now(), waitSeconds: 1);
        $village = $request->user()->villages()->with('buildings')->findOrFail($village);
        $this->current->set($request, $village);
        $now = CarbonImmutable::now();
        $filter = $request->query('suche');
        $wanted = is_string($filter) ? Resource::tryFrom($filter) : null;
        $target = $request->integer('ziel') ? Village::where('world_id', $village->world_id)->find($request->integer('ziel'), ['id', 'x', 'y']) : null;

        return view('market.show', [
            ...$this->view->resources($village, $now),
            ...$this->view->headline($village),
            'village' => $village,
            'target' => $target,
            'ownVillages' => $request->user()->villages()->whereKeyNot($village->id)->byName()->get(['id', 'name', 'x', 'y']),
            'total' => $this->market->merchantsTotal($village),
            'free' => $this->market->merchantsFree($village, $now),
            'wanted' => $wanted,
            'ownOffers' => MarketOffer::where('village_id', $village->id)->where('lots', '>', 0)->oldest('id')->get(),
            'offers' => MarketOffer::with(['village:id,user_id,name,x,y', 'village.user:id,name'])
                ->where('lots', '>', 0)
                ->whereRelation('village', 'user_id', '<>', $request->user()->id)
                ->whereRelation('village', 'world_id', $village->world_id)
                ->when($wanted, fn ($query) => $query->where('sell_resource', $wanted))
                ->orderByRaw('sell_amount / buy_amount desc')->orderBy('id')
                ->simplePaginate(config('game.social.per_page'))->withQueryString(),
            'travel' => fn (Village $other): int => $this->market->travelMs($village, $other),
            'transports' => TradeTransport::with(['origin:id,name,x,y', 'target:id,name,x,y'])
                ->where('status', OrderStatus::Active)
                ->where(fn ($query) => $query->where('origin_village_id', $village->id)->orWhere('target_village_id', $village->id))
                ->orderBy('arrives_at')->orderBy('id')->get(),
            'now' => $now,
        ]);
    }

    public function send(Request $request, int $village): RedirectResponse
    {
        $data = $request->validate([
            'x' => ['bail', 'required', 'integer', 'min:0'],
            'y' => ['bail', 'required', 'integer', 'min:0'],
            'goods' => ['bail', 'required', 'array:'.implode(',', array_column(Resource::cases(), 'value'))],
            'goods.*' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ]);
        $target = Village::where(['world_id' => $this->worlds->id(), 'x' => $data['x'], 'y' => $data['y']])->value('id')
            ?? throw ValidationException::withMessages(['x' => 'An diesen Koordinaten liegt kein Dorf.']);
        $goods = [];
        foreach (Resource::cases() as $resource) {
            $goods[$resource->value] = (int) ($data['goods'][$resource->value] ?? 0);
        }

        $this->action->run(
            $request->user(),
            $village,
            fn (Village $from, CarbonImmutable $now, Collection $villages) => $this->market->send($from, $villages[$target], $goods, $now),
            [$target],
        );

        return $this->back($village, 'Deine Händler sind unterwegs.');
    }

    public function offer(Request $request, int $village): RedirectResponse
    {
        $data = $request->validate([
            'sell' => ['bail', 'required', 'string', Rule::enum(Resource::class)],
            'buy' => ['bail', 'required', 'string', Rule::enum(Resource::class)],
            'sell_amount' => ['bail', 'required', 'integer', 'min:1', 'max:100000'],
            'buy_amount' => ['bail', 'required', 'integer', 'min:1', 'max:100000'],
            'lots' => ['bail', 'required', 'integer', 'min:1', 'max:'.config('game.market.max_lots')],
        ]);

        $this->action->run($request->user(), $village, fn (Village $village, CarbonImmutable $now) => $this->market->offer(
            $village,
            Resource::from($data['sell']), (int) $data['sell_amount'],
            Resource::from($data['buy']), (int) $data['buy_amount'],
            (int) $data['lots'],
            $now,
        ));

        return $this->back($village, 'Dein Angebot steht auf dem Markt.');
    }

    public function accept(Request $request, int $village, int $offer): RedirectResponse
    {
        $data = $request->validate(['take' => ['bail', 'required', 'integer', 'min:1', 'max:'.config('game.market.max_lots')]]);
        $seller = MarketOffer::whereKey($offer)->value('village_id');
        if ($seller === null) {
            return $this->back($village)->withErrors(['game' => 'Dieses Angebot gibt es nicht mehr.']);
        }

        $this->action->run(
            $request->user(),
            $village,
            fn (Village $buyer, CarbonImmutable $now, Collection $villages) => $this->market->accept($buyer, $villages[$seller], $offer, (int) $data['take'], $now),
            [$seller],
        );

        return $this->back($village, 'Handel abgeschlossen. Beide Seiten schicken ihre Händler los.');
    }

    public function withdraw(Request $request, int $village, int $offer): RedirectResponse
    {
        $this->action->run($request->user(), $village, fn (Village $village) => $this->market->withdraw($village, $offer));

        return $this->back($village, 'Das Angebot ist zurückgenommen.');
    }

    private function back(int $village, ?string $status = null): RedirectResponse
    {
        return redirect()->route('market.show', $village)->with('status', $status);
    }
}
