<?php

namespace App\Social;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Unterhaltungen zwischen Spielern. */
class Messenger
{
    /** @param  list<int>  $recipientIds */
    public function start(User $sender, array $recipientIds, string $subject, string $body): Conversation
    {
        return DB::transaction(function () use ($sender, $recipientIds, $subject, $body): Conversation {
            $conversation = Conversation::forceCreate(['subject' => $subject]);
            foreach (array_unique([$sender->id, ...$recipientIds]) as $userId) {
                ConversationParticipant::forceCreate(['conversation_id' => $conversation->id, 'user_id' => $userId]);
            }
            $this->write($conversation, $sender, $body);

            return $conversation;
        }, 3);
    }

    public function reply(Conversation $conversation, User $sender, string $body): void
    {
        DB::transaction(fn () => $this->write(Conversation::lockForUpdate()->findOrFail($conversation->id), $sender, $body), 3);
    }

    private function write(Conversation $conversation, User $sender, string $body): void
    {
        $message = Message::forceCreate(['conversation_id' => $conversation->id, 'user_id' => $sender->id, 'body' => $body]);
        $conversation->last_message_id = $message->id;
        $conversation->save();
        $conversation->participants()->where('user_id', $sender->id)->update(['read_message_id' => $message->id]);
    }
}
