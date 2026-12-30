<?php

namespace Tests\Feature;

use App\Enums\Building;
use App\Enums\OrderStatus;
use App\Game\Combat\Conquest;
use App\Game\Events\EventProcessor;
use App\Game\Trade\Market;
use App\Game\VillageView;
use App\Models\GameEvent;
use App\Models\MarketOffer;
use App\Models\TradeTransport;
use App\Models\Village;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MarketTest extends TestCase
{
    use RefreshDatabase;

    private Village $seller;

    private Village $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-05-01 12:00:00.000');
        // Minen auf 0: So ändern nur Händler den Bestand.
        config(['game.economy.production.base' => 0]);
        $this->seller = $this->village(100, 100);
        $this->buyer = $this->village(100, 110);
    }

    private function village(int $x, int $y, int $market = 5): Village
    {
        return Village::factory()->withBuildings(['market' => $market, 'storage' => 15])
            ->create(['x' => $x, 'y' => $y, 'wood' => 5_000_000, 'clay' => 5_000_000, 'iron' => 5_000_000]);
    }

    /** @return list<int> ganze Einheiten Holz, Lehm, Eisen */
    private function stock(Village $village): array
    {
        $village = $village->fresh();

        return [intdiv($village->wood, 1000), intdiv($village->clay, 1000), intdiv($village->iron, 1000)];
    }

    private function free(Village $village): int
    {
        return app(Market::class)->merchantsFree($village->fresh(), CarbonImmutable::now());
    }

    private function advance(string $time): void
    {
        Carbon::setTestNow("2026-05-01 {$time}");
        app(EventProcessor::class)->processDue(now());
        $this->assertSame(0, GameEvent::where('attempts', '>', 0)->count(), (string) GameEvent::max('error'));
    }

    /** @param array<string, mixed> $data */
    private function offer(array $data = [])
    {
        return $this->actingAs($this->seller->user)->post("/spiel/dorf/{$this->seller->id}/markt/anbieten",
            ['sell' => 'wood', 'sell_amount' => 1000, 'buy' => 'clay', 'buy_amount' => 500, 'lots' => 3, ...$data]);
    }

    private function accept(int $offer, int $take)
    {
        return $this->actingAs($this->buyer->user)->post("/spiel/dorf/{$this->buyer->id}/markt/angebot/{$offer}/annehmen", ['take' => $take]);
    }

    public function test_sending_moves_goods_and_binds_merchants_until_they_return(): void
    {
        $this->actingAs($this->seller->user)->post("/spiel/dorf/{$this->seller->id}/markt/senden",
            ['x' => 100, 'y' => 110, 'goods' => ['wood' => 1500, 'clay' => 600]])->assertSessionHasNoErrors();

        $this->assertSame([3500, 4400, 5000], $this->stock($this->seller));
        $this->assertSame(2, $this->free($this->seller)); // 2100 brauchen 3 von 5
        $this->assertSame([5000, 5000, 5000], $this->stock($this->buyer));

        $this->advance('13:00:00'); // 10 Felder x 6 Minuten
        $this->assertSame([6500, 5600, 5000], $this->stock($this->buyer));
        $this->assertSame(2, $this->free($this->seller));

        $this->advance('14:00:00');
        $this->assertSame(5, $this->free($this->seller));
    }

    public function test_goods_under_way_count_for_the_time_until_the_storage_is_full(): void
    {
        config(['game.economy.production.base' => 60]);
        $this->buyer->setLevel(Building::Woodcutter, 1);
        $this->buyer->save();
        $full = fn (): ?int => collect(app(VillageView::class)->resources($this->buyer->fresh(), CarbonImmutable::now())['resources'])->firstWhere('key', 'wood')['msUntilFull'];
        $before = $full();

        $this->actingAs($this->seller->user)->post("/spiel/dorf/{$this->seller->id}/markt/senden", ['x' => 100, 'y' => 110, 'goods' => ['wood' => 600]])->assertSessionHasNoErrors();
        // 600 Holz weniger zu fördern sind bei 60 je Stunde zehn Stunden.
        $this->assertEqualsWithDelta($before - 10 * 3_600_000, $after = $full(), 5);

        $overview = app(VillageView::class)->overview(collect([$this->buyer->fresh('buildings')]), CarbonImmutable::now());
        $this->assertSame($after, collect($overview[0]['resources'])->firstWhere('key', 'wood')['msUntilFull']);
        $arrives = TradeTransport::sole()->arrives_at;
        $this->advance($arrives->format('H:i:s.v'));
        $this->assertEqualsWithDelta($after - $arrives->diffInMilliseconds(Carbon::parse('2026-05-01 12:00:00'), true), $full(), 5);
    }

    public function test_sending_is_checked(): void
    {
        $url = "/spiel/dorf/{$this->seller->id}/markt/senden";
        $this->actingAs($this->seller->user);
        $abandoned = Village::factory()->withBuildings()->create(['user_id' => null, 'x' => 3, 'y' => 3]);

        foreach ([
            [['x' => 100, 'y' => 110, 'goods' => ['wood' => 5001]], 'game'],       // zu wenig Händler
            [['x' => 100, 'y' => 110, 'goods' => ['wood' => 0]], 'game'],
            [['x' => 100, 'y' => 100, 'goods' => ['wood' => 5]], 'game'],          // an sich selbst
            [['x' => $abandoned->x, 'y' => $abandoned->y, 'goods' => ['wood' => 5]], 'game'],
            [['x' => 1, 'y' => 1, 'goods' => ['wood' => 5]], 'x'],                 // dort ist nichts
            [['x' => 100, 'y' => 110, 'goods' => ['wood' => -5]], 'goods.wood'],
            [['x' => 100, 'y' => 110, 'goods' => ['gold' => 5]], 'goods'],
        ] as [$data, $error]) {
            $this->post($url, $data)->assertSessionHasErrors($error);
        }
        $this->assertSame([5000, 5000, 5000], $this->stock($this->seller));
        $this->assertDatabaseCount('trade_transports', 0);
        // Fremdes Dorf als Absender
        $this->actingAs($this->buyer->user)->post($url, ['x' => 100, 'y' => 110, 'goods' => ['wood' => 5]])->assertNotFound();
    }

    public function test_offer_reserves_goods_and_merchants(): void
    {
        $this->offer()->assertSessionHasNoErrors();

        $this->assertSame([2000, 5000, 5000], $this->stock($this->seller));
        $this->assertSame(2, $this->free($this->seller));

        // Zurücknehmen gibt beides frei.
        $this->post("/spiel/dorf/{$this->seller->id}/markt/angebot/".MarketOffer::sole()->id.'/zuruecknehmen')->assertSessionHasNoErrors();
        $this->assertSame([5000, 5000, 5000], $this->stock($this->seller));
        $this->assertSame(5, $this->free($this->seller));
        $this->assertDatabaseCount('market_offers', 0);
    }

    public function test_offer_rules(): void
    {
        $this->offer(['buy' => 'wood'])->assertSessionHasErrors('game');
        $this->offer(['buy_amount' => 333])->assertSessionHasErrors('game');  // über 3:1
        $this->offer(['buy_amount' => 3001])->assertSessionHasErrors('game'); // unter 1:3
        $this->offer(['lots' => 6])->assertSessionHasErrors('game');          // zu wenig Händler
        $this->offer(['lots' => 0])->assertSessionHasErrors('lots');
        $this->offer(['sell' => 'gold'])->assertSessionHasErrors('sell');
        $this->offer(['buy_amount' => 3000])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('market_offers', 1);
    }

    public function test_trade_delivers_to_both_sides(): void
    {
        $this->offer();
        $offer = MarketOffer::sole();
        $this->accept($offer->id, 2)->assertSessionHasNoErrors();

        $this->assertSame([5000, 4000, 5000], $this->stock($this->buyer));
        $this->assertSame(1, $offer->fresh()->lots);
        $this->assertSame(4, $this->free($this->buyer));  // 1000 Lehm
        $this->assertSame(2, $this->free($this->seller)); // 2 unterwegs, 1 im Angebot

        $this->advance('13:00:00');
        $this->assertSame([7000, 4000, 5000], $this->stock($this->buyer));
        $this->assertSame([2000, 6000, 5000], $this->stock($this->seller));
        $this->assertSame(2, TradeTransport::where('status', OrderStatus::Done)->count());
    }

    public function test_offer_cannot_be_oversold_or_bought_by_its_owner(): void
    {
        $this->offer();
        $id = MarketOffer::sole()->id;

        $this->accept($id, 4)->assertSessionHasErrors('game');
        $this->accept($id, 3)->assertSessionHasNoErrors();
        $this->accept($id, 1)->assertSessionHasErrors('game');
        $this->assertSame([5000, 3500, 5000], $this->stock($this->buyer));

        $this->offer(['sell' => 'iron', 'lots' => 1]);
        $second = Village::factory()->withBuildings(['market' => 1])->create(['user_id' => $this->seller->user_id, 'x' => 50, 'y' => 50, 'clay' => 900_000]);
        $this->post("/spiel/dorf/{$second->id}/markt/angebot/".MarketOffer::sole()->id.'/annehmen', ['take' => 1])->assertSessionHasErrors('game');
        // Nur der Anbieter darf zurücknehmen.
        $this->actingAs($this->buyer->user)->post("/spiel/dorf/{$this->buyer->id}/markt/angebot/".MarketOffer::sole()->id.'/zuruecknehmen')->assertSessionHasErrors('game');
    }

    public function test_conquest_returns_offered_goods_to_the_village(): void
    {
        $this->offer();
        $village = $this->seller->fresh('buildings');
        app(Conquest::class)->takeOver($village, $this->buyer->user_id, CarbonImmutable::now());
        $village->save();

        $this->assertDatabaseCount('market_offers', 0);
        $this->assertSame([5000, 5000, 5000], $this->stock($this->seller));
        $this->assertSame($this->buyer->user_id, $village->fresh()->user_id);
    }

    public function test_market_page(): void
    {
        $this->offer();
        $this->get('/spiel/markt')->assertOk()->assertSee('Deine Angebote')->assertSee('2 von 5');
        $this->actingAs($this->buyer->user)->get("/spiel/dorf/{$this->buyer->id}/markt")->assertOk()->assertSee('Tauschen')->assertSee('1:00:00');
        $this->get("/spiel/dorf/{$this->buyer->id}/markt?suche=iron")->assertSee('Gerade bietet niemand');
        $this->get("/spiel/dorf/{$this->buyer->id}/markt?suche[]=x&ziel=abc")->assertOk();

        $without = $this->village(1, 1, 0);
        $this->actingAs($without->user)->get('/spiel/markt')->assertOk()->assertSee('noch keinen Markt');
        $this->assertSame(0, $without->fresh()->level(Building::Market));
    }
}
