<?php

namespace App\Http\Controllers;

use App\Enums\ReportSubject;
use App\Game\Worlds;
use App\Models\ContentReport;
use App\Models\ConversationParticipant;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\Message;
use App\Models\User;
use App\Models\WorldPlayer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Spieler melden Inhalte an die Spielleitung. */
class ContentReportController extends Controller
{
    public function create(Request $request, string $type, int $id): View
    {
        [$author, $content] = $this->subject($request->user(), $type, $id);

        return view('moderation.report', ['type' => ReportSubject::from($type), 'id' => $id, 'author' => $author, 'content' => $content]);
    }

    public function store(Request $request, string $type, int $id): RedirectResponse
    {
        [$author, $content] = $this->subject($request->user(), $type, $id);
        $data = $request->validate(['reason' => ['bail', 'required', 'string', 'max:500']]);

        // Doppelte Meldungen derselben Sache ändern nichts.
        ContentReport::query()->insertOrIgnore([
            'reporter_id' => $request->user()->id, 'reported_id' => $author->id,
            'type' => $type, 'reference_id' => $id,
            'content' => $content, 'reason' => $data['reason'], 'created_at' => now(),
        ]);

        return redirect()->route('player', $author->id)->with('status', 'Danke, die Spielleitung sieht sich das an.');
    }

    /**
     * Melden kann man nur, was man auch lesen darf.
     *
     * @return array{User, string|null}
     */
    private function subject(User $user, string $type, int $id): array
    {
        if (ReportSubject::from($type) === ReportSubject::Player) {
            // Den Profiltext festhalten, falls er nach der Meldung verschwindet.
            $item = null;
            $text = WorldPlayer::where('user_id', $id)->where('world_id', app(Worlds::class)->id())->value('description');
            $authorId = $id;
        } elseif (ReportSubject::from($type) === ReportSubject::Message) {
            $item = Message::findOrFail($id);
            $authorId = $item->user_id;
            ConversationParticipant::where('conversation_id', $item->conversation_id)->where('user_id', $user->id)->firstOrFail();
        } else {
            $item = ForumPost::findOrFail($id);
            $authorId = $item->user_id;
            ForumThread::whereKey($item->forum_thread_id)
                ->where('tribe_id', $user->membership()->value('tribe_id'))->firstOrFail();
        }
        abort_if($authorId === null || $authorId === $user->id || $item?->isRemoved(), 404);

        return [User::findOrFail($authorId, ['id', 'name']), $item === null ? $text : $item->body];
    }
}
