<?php

namespace App\Game;

use App\Enums\EventType;
use App\Enums\MovementType;
use App\Enums\OrderStatus;
use App\Enums\Unit;
use App\Exceptions\GameRuleException;
use App\Models\GameEvent;
use App\Models\Movement;
use App\Models\User;
use App\Models\Village;
use App\Models\WorldPlayer;
use Carbon\CarbonImmutable;

/**
 * Truppen losschicken und zurückholen. Setzt die Sperre auf allen beteiligten
 * Dörfern voraus, auch auf dem Ziel: Beim Speichern einer Bewegung sperrt die
 * Datenbank wegen der Fremdschlüssel ohnehin beide. Ohne feste Reihenfolge
 * würden sich gleichzeitige Befehle gegenseitig blockieren.
 */
class Movements
{
    public function __construct(
        private readonly TroopRules $rules,
        private readonly Garrison $garrison,
    ) {}

    /** @param  array<string, int>  $amounts */
    public function send(User $user, Village $from, Village $to, MovementType $type, array $amounts, CarbonImmutable $now): Movement
    {
        $amounts = array_filter($amounts);
        $this->checkOrder($user, $from, $to, $type, $amounts);

        $this->garrison->remove($from->id, $from->id, $amounts);

        // Wer andere Spieler angreift oder ausspioniert, verzichtet auf seinen Schutz.
        if ($type->isHostile() && $to->user_id !== null) {
            WorldPlayer::where('user_id', $user->id)->where('world_id', $from->world_id)->update(['protected_until' => null]);
        }

        $arrivesAt = $now->addMilliseconds($this->rules->travelMs(self::distance($from, $to), $amounts));

        return $this->start($type, $from->id, $from->id, $to->id, $amounts, $now, $arrivesAt);
    }

    /**
     * Schickt Truppen heim, die bei jemandem zur Unterstützung stehen.
     */
    public function withdraw(Village $location, Village $home, CarbonImmutable $now): Movement
    {
        $amounts = $this->garrison->at($location->id, $home->id);
        if ($amounts === [] || $location->is($home)) {
            throw new GameRuleException('Dort stehen keine Truppen mehr.');
        }
        $this->garrison->remove($location->id, $home->id, $amounts);

        $arrivesAt = $now->addMilliseconds($this->rules->travelMs(self::distance($location, $home), $amounts));

        return $this->start(MovementType::Return, $home->id, $location->id, $home->id, $amounts, $now, $arrivesAt);
    }

    /** Ruft gerade losgeschickte Truppen zurück. */
    public function recall(Village $home, int $movementId, CarbonImmutable $now): Movement
    {
        $movement = Movement::with('units')->where('home_village_id', $home->id)->find($movementId);
        if ($movement === null || ! $this->canRecall($movement, $now)) {
            throw new GameRuleException('Diese Truppen lassen sich nicht mehr zurückrufen.');
        }

        $movement->status = OrderStatus::Cancelled;
        $movement->save();
        GameEvent::cancel(EventType::TroopsArrived, $movement->id);

        // Der Rückweg dauert so lange, wie sie schon unterwegs waren.
        $underway = max(1, $now->getTimestampMs() - $movement->departs_at->getTimestampMs());

        return $this->start(MovementType::Return, $home->id, $movement->target_village_id, $home->id, $movement->amounts(), $now, $now->addMilliseconds($underway));
    }

    public function canRecall(Movement $movement, CarbonImmutable $now): bool
    {
        return $movement->status === OrderStatus::Active
            && $movement->type !== MovementType::Return
            && $now->lessThanOrEqualTo($movement->departs_at->addMilliseconds($this->rules->recallMs()));
    }

    /**
     * Legt die Bewegung samt Ankunftsereignis an.
     *
     * @param  array<string, int>  $amounts
     * @param  array<string, int>  $loot  ganze Einheiten je Rohstoff
     */
    public function start(MovementType $type, int $homeId, int $originId, int $targetId, array $amounts, CarbonImmutable $departsAt, CarbonImmutable $arrivesAt, array $loot = []): Movement
    {
        $movement = Movement::forceCreate([
            'type' => $type,
            'home_village_id' => $homeId,
            'origin_village_id' => $originId,
            'target_village_id' => $targetId,
            'target_user_id' => Village::whereKey($targetId)->value('user_id'),
            'departs_at' => $departsAt,
            'arrives_at' => $arrivesAt,
            'status' => OrderStatus::Active,
            ...$loot,
        ]);
        foreach (array_filter($amounts) as $unit => $amount) {
            $movement->units()->forceCreate(['unit' => $unit, 'amount' => $amount]);
        }
        GameEvent::schedule(EventType::TroopsArrived, $movement->id, $arrivesAt);

        return $movement;
    }

    /** @param  array<string, int>  $amounts */
    private function checkOrder(User $user, Village $from, Village $to, MovementType $type, array $amounts): void
    {
        $onlyScouts = array_keys($amounts) === [Unit::Scout->value];

        $problem = match (true) {
            $from->is($to) => 'Die Truppen stehen schon in diesem Dorf.',
            $amounts === [] => 'Wähle mindestens eine Einheit aus.',
            $type === MovementType::Spy && ! $onlyScouts => 'Nur Späher können spionieren.',
            $type === MovementType::Attack && $onlyScouts => 'Späher allein können nicht angreifen. Wähle Spionage.',
            $type === MovementType::Support && $to->user_id === null => 'Verlassene Dörfer kannst du nicht unterstützen.',
            $type->isHostile() && $to->user_id === $user->id => 'Dieses Dorf gehört dir.',
            $type->isHostile() && ($to->user?->isProtected() ?? false) => 'Dieser Spieler steht noch unter Anfängerschutz.',
            default => null,
        };
        if ($problem !== null) {
            throw new GameRuleException($problem);
        }
    }

    public static function distance(Village $a, Village $b): float
    {
        return WorldMap::distance($a->x, $a->y, $b->x, $b->y);
    }
}
