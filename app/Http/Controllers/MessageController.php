<?php

namespace App\Http\Controllers;

use App\Exceptions\GameRuleException;
use App\Models\ConversationParticipant;
use App\Models\User;
use App\Social\Messenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function __construct(private readonly Messenger $messenger) {}

    public function index(Request $request): View
    {
        return view('messages.index', [
            'entries' => ConversationParticipant::with(['conversation.participants.user:id,name', 'conversation.lastMessage'])
                ->select('conversation_participants.*')
                ->join('conversations', 'conversations.id', '=', 'conversation_participants.conversation_id')
                ->where('conversation_participants.user_id', $request->user()->id)
                ->whereColumn('conversations.last_message_id', '>', 'cleared_message_id')
                ->orderByDesc('conversations.last_message_id')
                ->simplePaginate(config('game.social.per_page')),
        ]);
    }

    public function create(Request $request): View
    {
        return view('messages.create', [
            'to' => User::whereKey($request->integer('an'))->value('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['bail', 'required', 'string', 'max:500'],
            'subject' => ['bail', 'required', 'string', 'max:80'],
            ...$this->body(),
        ]);
        $conversation = $this->messenger->start($request->user(), $this->recipients($request->user(), $data['to']), $data['subject'], $data['body']);

        return redirect()->route('messages.show', $conversation->id)->with('status', 'Deine Nachricht ist verschickt.');
    }

    public function show(Request $request, int $conversation): View
    {
        $me = $this->own($request, $conversation);
        $messages = $me->conversation->messages()->with('user:id,name')
            ->where('id', '>', $me->cleared_message_id)->latest('id')
            ->simplePaginate(config('game.social.per_page'));

        // Nur bis zu dem, was wirklich angezeigt wird.
        $newest = $messages->first()->id ?? 0;
        if ($newest > $me->read_message_id) {
            ConversationParticipant::whereKey($me->id)->where('read_message_id', '<', $newest)->update(['read_message_id' => $newest]);
        }

        return view('messages.show', [
            'conversation' => $me->conversation,
            'others' => $me->conversation->participants()->with('user:id,name')->where('user_id', '<>', $me->user_id)->get()->pluck('user'),
            'messages' => $messages,
            'blockedIds' => $request->user()->blocked()->pluck('users.id')->all(),
        ]);
    }

    public function reply(Request $request, int $conversation): RedirectResponse
    {
        $me = $this->own($request, $conversation);
        // Zu zweit endet das Gespräch mit einer Blockierung. In Gruppen sieht nur
        // der Blockierende die Texte nicht mehr.
        $others = $me->conversation->participants()->with('user')->where('user_id', '<>', $me->user_id)->get();
        if ($others->count() === 1 && $others->first()->user->hasBlocked($request->user())) {
            throw new GameRuleException("{$others->first()->user->name} nimmt keine Nachrichten von dir an.");
        }
        $this->messenger->reply($me->conversation, $request->user(), $request->validate($this->body())['body']);

        return redirect()->route('messages.show', $conversation);
    }

    /** Löscht nur die eigene Ansicht. Neue Antworten holen die Unterhaltung zurück. */
    public function destroy(Request $request, int $conversation): RedirectResponse
    {
        $me = $this->own($request, $conversation);
        $seen = max($me->read_message_id, $me->cleared_message_id);
        $me->forceFill(['cleared_message_id' => $seen])->save();

        return redirect()->route('messages')->with('status', 'Die Unterhaltung ist gelöscht.');
    }

    private function own(Request $request, int $conversation): ConversationParticipant
    {
        return ConversationParticipant::with('conversation')
            ->where('user_id', $request->user()->id)->where('conversation_id', $conversation)->firstOrFail();
    }

    /** @return list<int> */
    private function recipients(User $sender, string $input): array
    {
        $names = collect(explode(',', $input))->map(fn (string $name): string => trim($name))->filter()
            ->unique(fn (string $name): string => mb_strtolower($name));
        $max = config('game.social.max_recipients');
        if ($names->isEmpty() || $names->count() > $max) {
            throw ValidationException::withMessages(['to' => "Gib einen bis {$max} Empfänger an."]);
        }

        $ids = [];
        foreach ($names as $name) {
            $recipient = User::where('name', $name)->first(['id', 'name']);
            $id = $recipient?->id;
            if ($id === null || $id === $sender->id) {
                throw ValidationException::withMessages(['to' => $id === null ? "Den Spieler „{$name}“ gibt es nicht." : 'Du kannst dir nicht selbst schreiben.']);
            }
            if ($recipient->hasBlocked($sender)) {
                throw ValidationException::withMessages(['to' => "{$recipient->name} nimmt keine Nachrichten von dir an."]);
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /** @return array<string, list<string>> */
    private function body(): array
    {
        return ['body' => ['bail', 'required', 'string', 'max:'.config('game.social.max_text')]];
    }
}
