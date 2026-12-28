<?php

namespace App\Http\Controllers;

use App\Enums\TribeRole;
use App\Game\Worlds;
use App\Models\Tribe;
use App\Models\TribeInvitation;
use App\Models\User;
use App\Social\Ranking;
use App\Social\Tribes;
use App\Support\Rules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TribeController extends Controller
{
    public function __construct(private readonly Tribes $tribes, private readonly Worlds $worlds) {}

    /** Der eigene Stamm oder, ohne Stamm, Gründung und Einladungen. */
    public function index(Request $request, Ranking $ranking): View
    {
        $invitations = TribeInvitation::with('tribe')->where('user_id', $request->user()->id)
            ->whereRelation('tribe', 'world_id', $this->worlds->id())->latest('id')->get();
        $membership = $request->user()->membership()->first();
        if ($membership === null) {
            return view('tribe.none', ['invitations' => $invitations]);
        }

        return $this->page($request, $ranking, $membership->tribe_id, $invitations);
    }

    public function show(Request $request, int $tribe, Ranking $ranking): View
    {
        return $this->page($request, $ranking, $tribe);
    }

    private function page(Request $request, Ranking $ranking, int $id, mixed $received = null): View
    {
        $tribe = Tribe::where('world_id', $this->worlds->id())->findOrFail($id);
        $points = $ranking->players()->where('tribe_id', $id)->pluck('points', 'id');
        $members = $tribe->members()->with('user:id,name')->get()
            ->sortByDesc(fn ($member): int => (int) ($points[$member->user_id] ?? 0))->values();
        $me = $members->firstWhere('user_id', $request->user()->id);

        return view('tribe.show', [
            'tribe' => $tribe,
            'members' => $members,
            'points' => $points,
            'rank' => $ranking->tribes()->where('id', $id)->first(),
            'me' => $me,
            'received' => $received ?? collect(),
            'invitations' => $me?->role->canManage() ? $tribe->invitations()->with('user:id,name')->latest('id')->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->tribes->found($request->user(), ...$this->profile($request));

        return $this->back('Dein Stamm ist gegründet.');
    }

    public function update(Request $request): RedirectResponse
    {
        $this->tribes->update($request->user(), ...$this->profile($request));

        return $this->back('Das Profil ist gespeichert.');
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate(['player' => ['bail', 'required', 'string', 'max:50']]);
        $guest = User::where('name', $data['player'])->first()
            ?? throw ValidationException::withMessages(['player' => 'Diesen Spieler gibt es nicht.']);
        $this->tribes->invite($request->user(), $guest);

        return $this->back("{$guest->name} ist eingeladen.");
    }

    public function revoke(Request $request, int $invitation): RedirectResponse
    {
        $this->tribes->revoke($request->user(), $invitation);

        return $this->back('Die Einladung ist zurückgenommen.');
    }

    public function accept(Request $request, int $invitation): RedirectResponse
    {
        $tribe = $this->tribes->accept($request->user(), $invitation);

        return $this->back("Willkommen bei {$tribe->name}.");
    }

    public function decline(Request $request, int $invitation): RedirectResponse
    {
        $this->tribes->decline($request->user(), $invitation);

        return $this->back('Die Einladung ist abgelehnt.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $dissolved = $this->tribes->leave($request->user());

        return $this->back($dissolved ? 'Der Stamm ist aufgelöst.' : 'Du hast den Stamm verlassen.');
    }

    public function dissolve(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bestätige das Auflösen mit dem Häkchen.']);
        $this->tribes->dissolve($request->user());

        return $this->back('Der Stamm ist aufgelöst.');
    }

    public function role(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['bail', 'required', 'string', Rule::enum(TribeRole::class)]]);
        $this->tribes->changeRole($request->user(), $user, TribeRole::from($data['role']));

        return $this->back('Die Rolle ist geändert.');
    }

    public function remove(Request $request, int $user): RedirectResponse
    {
        $this->tribes->remove($request->user(), $user);

        return $this->back('Das Mitglied ist entfernt.');
    }

    /** @return array{name: string, tag: string, description: string|null} */
    private function profile(Request $request): array
    {
        $data = $request->validate([
            'name' => ['bail', 'required', 'string', 'min:3', 'max:30', Rules::plainName()],
            'tag' => ['bail', 'required', 'string', 'min:2', 'max:6', 'regex:/\A[\p{L}\p{N}]+\z/u'],
            'description' => ['nullable', 'string', 'max:'.config('game.social.max_text')],
        ], ['tag.regex' => 'Das Kürzel darf nur Buchstaben und Ziffern enthalten.'], ['name' => 'Stammesname']);

        return ['name' => $data['name'], 'tag' => $data['tag'], 'description' => $data['description'] ?? null];
    }

    private function back(string $status): RedirectResponse
    {
        return redirect()->route('tribe')->with('status', $status);
    }
}
