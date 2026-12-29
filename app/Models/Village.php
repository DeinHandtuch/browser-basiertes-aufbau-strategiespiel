<?php

namespace App\Models;

use App\Enums\Building;
use App\Enums\OrderStatus;
use App\Enums\Resource;
use App\Exceptions\GameRuleException;
use App\Game\Construction;
use App\Game\Economy;
use App\Game\Recruitment;
use App\Game\Worlds;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\VillageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property int $id
 * @property int $world_id
 * @property int|null $user_id leer = verlassenes Dorf
 * @property string $name
 * @property int $x
 * @property int $y
 * @property int $wood Tausendstel, Stand resources_at
 * @property int $clay Tausendstel, Stand resources_at
 * @property int $iron Tausendstel, Stand resources_at
 * @property CarbonImmutable $resources_at
 * @property int $points
 * @property int $loyalty Zustimmung, Stand loyalty_at
 * @property CarbonImmutable $loyalty_at
 * @property CarbonImmutable|null $grown_at letzter Ausbau, solange es verlassen ist
 * @property Collection<int, VillageBuilding> $buildings
 */
class Village extends Model
{
    /** @use HasFactory<VillageFactory> */
    use HasFactory;

    // Spielzeiten sind auf die Millisekunde genau.
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'wood' => 'integer',
            'clay' => 'integer',
            'iron' => 'integer',
            'resources_at' => 'immutable_datetime',
            'points' => 'integer',
            'loyalty' => 'integer',
            'loyalty_at' => 'immutable_datetime',
            'grown_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<VillageBuilding, $this> */
    public function buildings(): HasMany
    {
        return $this->hasMany(VillageBuilding::class);
    }

    /** @return HasMany<BuildOrder, $this> */
    public function buildOrders(): HasMany
    {
        return $this->hasMany(BuildOrder::class);
    }

    /**
     * Laufende Bauaufträge in ihrer Reihenfolge.
     *
     * @return Collection<int, BuildOrder>
     */
    public function buildQueue(): Collection
    {
        return $this->buildOrders()->where('status', OrderStatus::Active)->oldest('id')->get();
    }

    /** @return array<string, int> Stufe je Gebäude, auch 0 */
    public function levels(): array
    {
        $levels = [];
        foreach (Building::cases() as $building) {
            $levels[$building->value] = $this->level($building);
        }

        return $levels;
    }

    /**
     * Stufen, wie sie nach allen laufenden Aufträgen sein werden.
     *
     * @param  iterable<BuildOrder>  $queue
     * @return array<string, int>
     */
    public function plannedLevels(iterable $queue): array
    {
        $levels = $this->levels();
        foreach ($queue as $order) {
            $levels[$order->building->value] = $order->target_level;
        }

        return $levels;
    }

    public function level(Building $building): int
    {
        return $this->buildings->firstWhere('building', $building)->level ?? 0;
    }

    /** Setzt eine Gebäudestufe und rechnet die Punkte neu. Das Dorf speichert der Aufrufer. */
    public function setLevel(Building $building, int $level): void
    {
        $this->buildings()->updateOrInsert(
            ['village_id' => $this->id, 'building' => $building->value],
            ['level' => $level],
        );
        $this->load('buildings');
        $this->points = app(Construction::class)->points($this->levels());
    }

    /** Zustimmung zu einem Zeitpunkt, sie erholt sich mit der Zeit. */
    public function loyaltyAt(CarbonInterface $time): int
    {
        $perPoint = $this->msPerLoyaltyPoint();

        return $perPoint === null ? $this->loyalty : min(config('game.combat.loyalty.max'), $this->loyalty + intdiv(
            max(0, $time->getTimestampMs() - $this->loyalty_at->getTimestampMs()),
            $perPoint,
        ));
    }

    /** null, wenn sich die Zustimmung in dieser Welt nicht erholt. */
    private function msPerLoyaltyPoint(): ?int
    {
        $perHour = app(Worlds::class)->loyaltyPerHour($this->world_id);

        return $perHour <= 0 ? null : max(1, (int) round(3_600_000 / $perHour));
    }

    /** Bestand zu einem Zeitpunkt in Tausendsteln, ohne etwas zu speichern. */
    public function stockAt(Resource $resource, CarbonInterface $time): int
    {
        // Ausdrücklich das Tempo dieses Dorfs, egal welche Welt gerade gilt.
        return app(Economy::class)->atSpeed(app(Worlds::class)->productionSpeed($this->world_id))->stockAfter(
            $this->{$resource->value},
            $this->level($resource->producer()),
            $this->level(Building::Storage),
            $time->getTimestampMs() - $this->resources_at->getTimestampMs(),
        );
    }

    /**
     * Schreibt Rohstoffe und fertig ausgebildete Truppen zum Zeitpunkt fest.
     * Muss vor jeder Änderung an Rohstoffen, Minen, Lager oder Truppen laufen,
     * in einer Transaktion auf dem gesperrten Dorf. Das Dorf selbst speichert
     * der Aufrufer.
     */
    public function settle(CarbonInterface $time): void
    {
        if ($time->getTimestampMs() < $this->resources_at->getTimestampMs()) {
            throw new LogicException("Dorf {$this->id} ist bereits über diesen Zeitpunkt hinaus abgerechnet.");
        }

        $this->settleResources($time);

        // Angebrochene Punkte der Zustimmung nicht verlieren: Zeit nur um ganze vorrücken.
        $loyalty = $this->loyaltyAt($time);
        $this->loyalty_at = $loyalty >= config('game.combat.loyalty.max')
            ? $time
            : $this->loyalty_at->addMilliseconds(($loyalty - $this->loyalty) * ($this->msPerLoyaltyPoint() ?? 0));
        $this->loyalty = $loyalty;

        app(Recruitment::class)->settle($this, $time);
    }

    /** Schreibt nur die Rohstoffe fest, mit dem Tempo, das bis dahin galt. */
    public function settleResources(CarbonInterface $time): void
    {
        foreach (Resource::cases() as $resource) {
            $this->{$resource->value} = $this->stockAt($resource, $time);
        }
        $this->resources_at = $time;
    }

    /**
     * Zieht Kosten vom frisch abgerechneten Bestand ab.
     *
     * @param  array<string, int>  $cost  ganze Einheiten je Rohstoff
     */
    public function pay(array $cost): void
    {
        foreach (Resource::cases() as $resource) {
            if ($this->{$resource->value} < $cost[$resource->value] * Economy::MILLI) {
                throw new GameRuleException('Dafür hast du nicht genug Rohstoffe.');
            }
        }
        foreach (Resource::cases() as $resource) {
            $this->{$resource->value} -= $cost[$resource->value] * Economy::MILLI;
        }
    }

    /**
     * Schreibt Rohstoffe gut. Was nicht ins Lager passt, ist verloren.
     *
     * @param  array<string, int>  $amounts  ganze Einheiten je Rohstoff
     */
    public function receive(array $amounts): void
    {
        $capacity = app(Economy::class)->storageCapacity($this->level(Building::Storage)) * Economy::MILLI;

        foreach (Resource::cases() as $resource) {
            $this->{$resource->value} = min($capacity, $this->{$resource->value} + $amounts[$resource->value] * Economy::MILLI);
        }
    }

    /**
     * Nach Namen, wie man es erwartet: erst Zahlen der Größe nach (2 vor 10), dann das Alphabet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeByName(Builder $query): void
    {
        $query->orderByRaw('natural_sort_key(villages.name)')->orderBy('villages.id');
    }
}
