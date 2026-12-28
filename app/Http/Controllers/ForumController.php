<?php

namespace App\Http\Controllers;

use App\Models\ForumThread;
use App\Models\TribeMember;
use App\Models\User;
use App\Social\Forum;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Nur für Mitglieder. Fremde Themen verhalten sich, als gäbe es sie nicht. */
class ForumController extends Controller
{
    public function __construct(private readonly Forum $forum) {}

    public function index(Request $request): View
    {
        $me = $this->member($request->user());

        return view('forum.index', [
            'tribe' => $me->tribe,
            'threads' => ForumThread::with(['user:id,name', 'lastPost.user:id,name'])->withCount('posts')
                ->where('tribe_id', $me->tribe_id)
                ->orderByDesc('pinned')->orderByDesc('last_post_id')
                ->simplePaginate(config('game.social.per_page')),
            'read' => DB::table('forum_reads')->where('user_id', $me->user_id)->pluck('read_post_id', 'forum_thread_id'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('forum.create', ['tribe' => $this->member($request->user())->tribe]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->member($request->user());
        $data = $request->validate([
            'title' => ['bail', 'required', 'string', 'min:3', 'max:80'],
            ...$this->body(),
        ]);
        $thread = $this->forum->open($me->tribe_id, $request->user(), $data['title'], $data['body']);

        return redirect()->route('forum.show', $thread->id);
    }

    public function show(Request $request, int $thread): View
    {
        $me = $this->member($request->user());
        $thread = $this->thread($me, $thread);
        $perPage = config('game.social.per_page');
        // Ohne Seitenangabe zum Neuesten springen.
        $page = $request->has('page') ? null : max(1, (int) ceil($thread->posts()->count() / $perPage));
        $posts = $thread->posts()->with('user:id,name')->oldest('id')->paginate($perPage, page: $page);

        if ($posts->isNotEmpty()) {
            $this->forum->markRead($thread, $request->user(), $posts->last()->id);
        }

        return view('forum.show', ['thread' => $thread, 'posts' => $posts, 'me' => $me, 'first' => $thread->posts()->min('id')]);
    }

    public function reply(Request $request, int $thread): RedirectResponse
    {
        $thread = $this->thread($this->member($request->user()), $thread);
        $this->forum->reply($thread, $request->user(), $request->validate($this->body())['body']);

        return redirect()->route('forum.show', $thread->id);
    }

    public function pin(Request $request, int $thread): RedirectResponse
    {
        return $this->toggle($request, $thread, 'pinned');
    }

    public function close(Request $request, int $thread): RedirectResponse
    {
        return $this->toggle($request, $thread, 'closed');
    }

    public function destroy(Request $request, int $thread): RedirectResponse
    {
        $this->thread($this->manager($request), $thread)->delete();

        return redirect()->route('forum')->with('status', 'Das Thema ist gelöscht.');
    }

    /** Eigene Beiträge löscht jeder selbst, fremde nur Anführung und Rat. */
    public function destroyPost(Request $request, int $thread, int $post): RedirectResponse
    {
        $me = $this->member($request->user());
        $thread = $this->thread($me, $thread);
        $post = $thread->posts()->findOrFail($post);
        abort_unless($post->user_id === $me->user_id || $me->role->canManage(), 403);
        // Der erste Beitrag trägt das Thema.
        abort_if($post->id === $thread->posts()->min('id'), 403);
        $post->delete();

        return redirect()->route('forum.show', $thread->id)->with('status', 'Der Beitrag ist gelöscht.');
    }

    private function toggle(Request $request, int $id, string $field): RedirectResponse
    {
        $thread = $this->thread($this->manager($request), $id);
        $thread->forceFill([$field => ! $thread->{$field}])->save();

        return redirect()->route('forum.show', $thread->id);
    }

    private function member(User $user): TribeMember
    {
        return $user->membership()->with('tribe')->firstOrFail();
    }

    private function manager(Request $request): TribeMember
    {
        $me = $this->member($request->user());
        abort_unless($me->role->canManage(), 403);

        return $me;
    }

    private function thread(TribeMember $me, int $id): ForumThread
    {
        return ForumThread::where('tribe_id', $me->tribe_id)->findOrFail($id);
    }

    /** @return array<string, list<string>> */
    private function body(): array
    {
        return ['body' => ['bail', 'required', 'string', 'max:'.config('game.social.max_text')]];
    }
}
