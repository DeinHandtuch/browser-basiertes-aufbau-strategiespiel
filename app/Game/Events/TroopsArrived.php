<?php

namespace App\Game\Events;

use App\Enums\MovementType;
use App\Enums\OrderStatus;
use App\Game\Combat\AttackResolver;
use App\Game\Combat\SpyResolver;
use App\Game\Garrison;
use App\Game\Movements;
use App\Models\GameEvent;
use App\Models\Movement;
use App\Models\User;
use App\Models\Village;
use Illuminate\Support\Collection;

class TroopsArrived implements EventHandler
{
    public function __construct(
        private readonly Garrison $garrison,
        private readonly Movements $movements,
        private readonly AttackResolver $attack,
        private readonly SpyResolver $spy,
    ) {}

    public function villageIds(GameEvent $event): array
    {
        $movement = Movement::findOrFail($event->reference_id);

        return [$movement->origin_village_id, $movement->target_village_id];
    }

    public function handle(GameEvent $event, Collection $villages): void
    {
        $movement = Movement::with('units')->lockForUpdate()->findOrFail($event->reference_id);
        $origin = $villages[$movement->origin_village_id];
        $target = $villages[$movement->target_village_id];
        $target->settle($event->due_at);

        match (true) {
            $movement->type === MovementType::Return => $this->comeHome($movement, $target),
            $this->mustTurnBack($movement, $origin, $target) => $this->turnBack($movement, $event),
            $movement->type === MovementType::Support => $this->garrison->add($target->id, $movement->home_village_id, $movement->amounts()),
            $movement->type === MovementType::Attack => $this->attack->resolve($movement, $origin, $target, $event->due_at),
            $movement->type === MovementType::Spy => $this->spy->resolve($movement, $origin, $target, $event->due_at),
        };

        $target->save();
        $movement->status = OrderStatus::Done;
        $movement->save();
    }

    /** Das Dorf kann unterwegs den Besitzer gewechselt haben. */
    private function mustTurnBack(Movement $movement, Village $home, Village $target): bool
    {
        if ($movement->type === MovementType::Support) {
            // Hilfe gilt dem Spieler, für den sie losgeschickt wurde.
            return $target->user_id === null
                || ($target->user_id !== $movement->target_user_id && $target->user_id !== $home->user_id);
        }

        return $target->user_id !== null
            && ($target->user_id === $home->user_id || User::findOrFail($target->user_id)->isProtectedAt($movement->arrives_at));
    }

    private function turnBack(Movement $movement, GameEvent $event): void
    {
        $duration = $movement->arrives_at->getTimestampMs() - $movement->departs_at->getTimestampMs();

        $this->movements->start(
            MovementType::Return,
            $movement->home_village_id,
            $movement->target_village_id,
            $movement->home_village_id,
            $movement->amounts(),
            $event->due_at,
            $event->due_at->addMilliseconds($duration),
        );
    }

    private function comeHome(Movement $movement, Village $home): void
    {
        $this->garrison->add($home->id, $home->id, $movement->amounts());
        $home->receive(['wood' => $movement->wood, 'clay' => $movement->clay, 'iron' => $movement->iron]);
    }
}
