<?php

namespace App\Game\Trade;

use App\Enums\Building;
use App\Enums\EventType;
use App\Enums\OrderStatus;
use App\Enums\Resource;
use App\Exceptions\GameRuleException;
use App\Game\Movements;
use App\Game\Worlds;
use App\Models\GameEvent;
use App\Models\MarketOffer;
use App\Models\TradeTransport;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Händler, Transporte und Tauschangebote. Alle Änderungen setzen gesperrte
 * Dörfer voraus, siehe VillageAction.
 */
class Market
{
    public function merchantsTotal(Village $village): int
    {
        return $village->level(Building::Market) * config('game.market.merchants_per_level');
    }

    public function merchantsFree(Village $village, CarbonImmutable $now): int
    {
        $travelling = TradeTransport::where('origin_village_id', $village->id)
            ->where('returns_at', '>', $now->format('Y-m-d H:i:s.v'))->sum('merchants');
        // Wer etwas anbietet, muss es auch liefern können.
        $offering = MarketOffer::where('village_id', $village->id)->sum(DB::raw('lots * merchants_per_lot'));

        return max(0, $this->merchantsTotal($village) - (int) $travelling - (int) $offering);
    }

    public function merchantsFor(int $amount): int
    {
        return (int) ceil($amount / config('game.market.capacity'));
    }

    public function travelMs(Village $a, Village $b): int
    {
        return max(1, (int) round(Movements::distance($a, $b) * config('game.market.minutes_per_field') * 60_000 / app(Worlds::class)->speed()));
    }

    /** @param  array<string, int>  $goods */
    public function send(Village $from, Village $to, array $goods, CarbonImmutable $now): TradeTransport
    {
        $problem = match (true) {
            $from->is($to) => 'Die Rohstoffe liegen schon in diesem Dorf.',
            array_sum($goods) < 1 => 'Gib an, wie viele Rohstoffe du senden willst.',
            $to->user_id === null => 'In einem verlassenen Dorf nimmt niemand Rohstoffe an.',
            default => null,
        };
        if ($problem !== null) {
            throw new GameRuleException($problem);
        }

        $merchants = $this->merchantsFor(array_sum($goods));
        $this->needMerchants($from, $merchants, $now);
        $from->pay($goods);

        return $this->dispatch($from, $to, $goods, $merchants, $now);
    }

    public function offer(Village $village, Resource $sell, int $sellAmount, Resource $buy, int $buyAmount, int $lots, CarbonImmutable $now): MarketOffer
    {
        $ratio = config('game.market.max_ratio');
        $problem = match (true) {
            $sell === $buy => 'Wähle zwei verschiedene Rohstoffe.',
            $sellAmount > $buyAmount * $ratio || $buyAmount > $sellAmount * $ratio => "Der Tausch darf höchstens 1:{$ratio} oder {$ratio}:1 sein.",
            MarketOffer::where('village_id', $village->id)->where('lots', '>', 0)->count() >= config('game.market.max_offers') => 'Mehr Angebote gleichzeitig sind nicht möglich.',
            default => null,
        };
        if ($problem !== null) {
            throw new GameRuleException($problem);
        }

        $perLot = $this->merchantsFor($sellAmount);
        $this->needMerchants($village, $perLot * $lots, $now);
        $village->pay($this->goods($sell, $sellAmount * $lots));

        return MarketOffer::forceCreate([
            'village_id' => $village->id,
            'sell_resource' => $sell, 'sell_amount' => $sellAmount,
            'buy_resource' => $buy, 'buy_amount' => $buyAmount,
            'lots' => $lots, 'merchants_per_lot' => $perLot,
        ]);
    }

    /** Beide Seiten schicken ihre Händler gleichzeitig los. */
    public function accept(Village $buyer, Village $seller, int $offerId, int $lots, CarbonImmutable $now): MarketOffer
    {
        $offer = MarketOffer::where('village_id', $seller->id)->lockForUpdate()->find($offerId);
        $problem = match (true) {
            $offer === null || $offer->lots < 1 => 'Dieses Angebot gibt es nicht mehr.',
            $offer->lots < $lots => "Von diesem Angebot sind nur noch {$offer->lots} Pakete da.",
            $seller->user_id === $buyer->user_id => 'Das ist dein eigenes Angebot. Sende die Rohstoffe direkt.',
            default => null,
        };
        if ($problem !== null) {
            throw new GameRuleException($problem);
        }

        $price = $offer->buy_amount * $lots;
        $merchants = $this->merchantsFor($price);
        $this->needMerchants($buyer, $merchants, $now);
        $buyer->pay($this->goods($offer->buy_resource, $price));

        // Die Ware hat der Anbieter schon beim Einstellen abgegeben.
        $offer->lots -= $lots;
        $offer->lots > 0 ? $offer->save() : $offer->delete();

        $this->dispatch($buyer, $seller, $this->goods($offer->buy_resource, $price), $merchants, $now);
        $this->dispatch($seller, $buyer, $this->goods($offer->sell_resource, $offer->sell_amount * $lots), $offer->merchants_per_lot * $lots, $now);

        return $offer;
    }

    /** Nimmt ein Angebot zurück. Was nicht mehr ins Lager passt, ist verloren. */
    public function withdraw(Village $village, int $offerId): void
    {
        $offer = MarketOffer::where('village_id', $village->id)->where('lots', '>', 0)->lockForUpdate()->find($offerId)
            ?? throw new GameRuleException('Dieses Angebot gibt es nicht mehr.');

        $village->receive($this->goods($offer->sell_resource, $offer->sell_amount * $offer->lots));
        $offer->delete();
    }

    /** Bei einer Eroberung verfallen Angebote, die Ware bleibt im Dorf. */
    public function withdrawAll(Village $village): void
    {
        foreach (MarketOffer::where('village_id', $village->id)->where('lots', '>', 0)->pluck('id') as $id) {
            $this->withdraw($village, $id);
        }
    }

    /** @return array<string, int> */
    private function goods(Resource $resource, int $amount): array
    {
        return [...array_fill_keys(array_column(Resource::cases(), 'value'), 0), $resource->value => $amount];
    }

    private function needMerchants(Village $village, int $needed, CarbonImmutable $now): void
    {
        $free = $this->merchantsFree($village, $now);
        if ($needed > $free) {
            throw new GameRuleException("Dafür brauchst du {$needed} Händler, frei sind {$free}.");
        }
    }

    /** @param  array<string, int>  $goods */
    private function dispatch(Village $from, Village $to, array $goods, int $merchants, CarbonImmutable $now): TradeTransport
    {
        $travel = $this->travelMs($from, $to);
        $transport = TradeTransport::forceCreate([
            'origin_village_id' => $from->id,
            'target_village_id' => $to->id,
            ...$goods,
            'merchants' => $merchants,
            'departs_at' => $now,
            'arrives_at' => $now->addMilliseconds($travel),
            'returns_at' => $now->addMilliseconds($travel * 2),
            'status' => OrderStatus::Active,
        ]);
        GameEvent::schedule(EventType::TradeArrived, $transport->id, $transport->arrives_at);

        return $transport;
    }
}
