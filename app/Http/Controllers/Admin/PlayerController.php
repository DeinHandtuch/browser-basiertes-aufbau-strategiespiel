<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\AdminAction;
use App\Models\ContentReport;
use App\Models\MultiAccountFlag;
use App\Models\PlayerLogin;
use App\Models\TribeMember;
use App\Models\User;
use App\Models\WorldPlayer;
use App\Moderation\Sanctions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlayerController extends Controller
{
    public function __construct(private readonly Sanctions $sanctions) {}

    public function index(Request $request): View
    {
        $input = $request->query('suche');
        $search = is_string($input) ? mb_substr(trim($input), 0, 100) : '';
        $pattern = addcslashes($search, '%_\\').'%';

        return view('admin.players', [
            'search' => $search,
            'onlyBanned' => $request->boolean('gesperrt'),
            'players' => User::query()
                ->when($request->boolean('gesperrt'), fn ($query) => $query->where('banned_until', '>', now()))
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', $pattern)
                    // E-Mail-Adressen sehen nur Admins, also dürfen auch nur sie danach suchen.
                    ->when($request->user()->role === UserRole::Admin, fn ($q) => $q->orWhere('email', 'like', $pattern))))
                ->latest('id')->simplePaginate(config('game.social.per_page'))->withQueryString(),
        ]);
    }

    public function show(Request $request, int $user): View
    {
        $player = User::withCount('allVillages')->findOrFail($user);

        $worlds = WorldPlayer::with(['world', WorldPlayer::IMAGE])->where('user_id', $user)->oldest('id')->get();

        return view('admin.player', [
            'player' => $player,
            'worlds' => $worlds->pluck('world.name'),
            'profiles' => $worlds->filter(fn (WorldPlayer $profile): bool => $profile->description !== null || $profile->image !== null),
            'tribes' => TribeMember::with('tribe')->where('user_id', $user)->get()->pluck('tribe.name'),
            'outranks' => $request->user()->role->rank() > $player->role->rank(),
            // IP-Adressen sehen nur Admins.
            'logins' => $request->user()->role === UserRole::Admin
                ? PlayerLogin::where('user_id', $user)->whereNotNull('ip')->latest('seen_at')->limit(20)->get() : collect(),
            'isAdmin' => $request->user()->role === UserRole::Admin,
            'reports' => ContentReport::with(['reporter:id,name', 'reported:id,name,role'])->where('reported_id', $user)->latest('id')->limit(20)->get(),
            'flags' => MultiAccountFlag::with(['userA:id,name', 'userB:id,name'])
                ->where(fn ($query) => $query->where('user_a_id', $user)->orWhere('user_b_id', $user))->orderByDesc('score')->limit(20)->get(),
            'actions' => AdminAction::with(['user:id,name', 'target:id,name'])->where('target_id', $user)->latest('id')->limit(20)->get(),
        ]);
    }

    public function ban(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['bail', 'required', 'integer', Rule::in(config('game.moderation.ban_days'))],
            'reason' => ['bail', 'required', 'string', 'max:200'],
        ]);
        $this->sanctions->ban($request->user(), User::findOrFail($user), (int) $data['days'], $data['reason']);

        return $this->back($user, 'Das Konto ist gesperrt.');
    }

    public function unban(Request $request, int $user): RedirectResponse
    {
        $this->sanctions->unban($request->user(), User::findOrFail($user));

        return $this->back($user, 'Die Sperre ist aufgehoben.');
    }

    public function rename(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['name' => RegisterRequest::nameRules()], RegisterRequest::nameMessages());
        $this->sanctions->rename($request->user(), User::findOrFail($user), $data['name']);

        return $this->back($user, 'Der Name ist geändert.');
    }

    public function clearProfile(Request $request, int $user, int $world): RedirectResponse
    {
        $part = $request->validate(['part' => ['bail', 'nullable', 'string', Rule::in(['text', 'image'])]])['part'] ?? null;
        $profile = WorldPlayer::with('world')->where('user_id', $user)->where('world_id', $world)->firstOrFail();
        $this->sanctions->clearProfile($request->user(), User::findOrFail($user), $profile, $part);

        // Die Knöpfe stehen auch auf der öffentlichen Seite des Spielers.
        return back(fallback: route('admin.player', $user))
            ->with('status', ['text' => 'Die Beschreibung ist gelöscht.', 'image' => 'Das Profilbild ist gelöscht.'][$part] ?? 'Das Profil ist geleert.');
    }

    public function role(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['bail', 'required', 'string', Rule::enum(UserRole::class)]]);
        $this->sanctions->changeRole($request->user(), User::findOrFail($user), UserRole::from($data['role']));

        return $this->back($user, 'Die Rolle ist geändert.');
    }

    private function back(int $user, string $status): RedirectResponse
    {
        return redirect()->route('admin.player', $user)->with('status', $status);
    }
}
