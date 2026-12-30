<?php

namespace App\Game;

use App\Enums\MovementType;
use App\Enums\OrderStatus;
use App\Models\ConversationParticipant;
use App\Models\Movement;
use App\Models\ReportRecipient;
use App\Models\TradeTransport;
use App\Models\User;
use App\Models\Village;

/**
 * Kurzer Stand eines Spielers in der aktuellen Welt. Jede Spielseite trägt ihn
 * in sich, live.js fragt ihn regelmäßig ab. Weicht er ab, gibt es Neues.
 */
class LiveNews
{
    public function __construct(private readonly Worlds $worlds) {}

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $world = $this->worlds->id();
        $villages = Village::where('user_id', $user->id)->where('world_id', $world)->pluck('id')->all();

        // Nur was der Spieler auch sehen darf: Fremde Späher bleiben unbemerkt.
        $arriving = Movement::whereIn('target_village_id', $villages)->where('status', OrderStatus::Active)
            ->whereIn('type', [MovementType::Attack, MovementType::Support])
            ->oldest('arrives_at')->oldest('id')->toBase()->get(['id', 'type', 'target_village_id']);
        $attacks = $arriving->where('type', MovementType::Attack->value);
        $next = $attacks->first()?->target_village_id;

        return [
            'world' => $world,
            'messages' => $user->unreadMessages(),
            'lastMessage' => (int) ConversationParticipant::where('user_id', $user->id)
                ->join('conversations', 'conversations.id', '=', 'conversation_participants.conversation_id')
                ->whereColumn('conversations.last_message_id', '>', 'cleared_message_id')->max('conversations.last_message_id'),
            'reports' => $user->unreadReports(),
            'lastReport' => (int) ReportRecipient::where('user_id', $user->id)->whereNull('deleted_at')
                ->whereRelation('report', 'world_id', $world)->max('id'),
            'tribe' => $user->tribeNews(),
            'attacks' => $attacks->count(),
            'lastAttack' => (int) $attacks->max('id'),
            'attackUrl' => $next === null ? null : route('village.show', $next).'#truppenbewegungen',
            'arriving' => $arriving->count(),
            'lastArriving' => (int) $arriving->max('id'),
            'lastTransport' => (int) TradeTransport::whereIn('target_village_id', $villages)->max('id'),
        ];
    }
}
