<?php

namespace App\Social;

use App\Exceptions\GameRuleException;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Stammesforum. Wer zugreifen darf, prüft der ForumController. */
class Forum
{
    public function open(int $tribeId, User $user, string $title, string $body): ForumThread
    {
        return DB::transaction(function () use ($tribeId, $user, $title, $body): ForumThread {
            $thread = ForumThread::forceCreate(['tribe_id' => $tribeId, 'user_id' => $user->id, 'title' => $title]);
            $this->write($thread, $user, $body);

            return $thread;
        }, 3);
    }

    public function reply(ForumThread $thread, User $user, string $body): void
    {
        DB::transaction(function () use ($thread, $user, $body): void {
            $thread = ForumThread::lockForUpdate()->findOrFail($thread->id);
            if ($thread->closed) {
                throw new GameRuleException('Dieses Thema ist geschlossen.');
            }
            $this->write($thread, $user, $body);
        }, 3);
    }

    /** Merkt sich nur den weitesten Stand, Zurückblättern macht nichts ungelesen. */
    public function markRead(ForumThread $thread, User $user, int $postId): void
    {
        DB::statement(
            'insert into forum_reads (forum_thread_id, user_id, read_post_id) values (?, ?, ?)
             on duplicate key update read_post_id = greatest(read_post_id, values(read_post_id))',
            [$thread->id, $user->id, $postId],
        );
    }

    private function write(ForumThread $thread, User $user, string $body): void
    {
        $post = ForumPost::forceCreate(['forum_thread_id' => $thread->id, 'user_id' => $user->id, 'body' => $body]);
        $thread->last_post_id = $post->id;
        $thread->save();
        $this->markRead($thread, $user, $post->id);
    }
}
