<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlayerLogin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** IP-Adressen und Browser der Spieler, nur für Admins. */
class AccessController extends Controller
{
    use DeletesSelection;

    public function index(Request $request): View
    {
        $search = $this->search($request->query('suche'));

        return view('admin.access', [
            'search' => $search,
            'logins' => $this->matching($search)->with('user:id,name')->latest('seen_at')->latest('id')
                ->simplePaginate(config('game.social.per_page'))->withQueryString(),
            'newest' => $this->matching($search)->max('id'),
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $search = $this->search($request->input('suche'));
        $count = $this->deleteSelection($request, $this->matching($search));

        return redirect()->route('admin.access', array_filter(['suche' => $search]))
            ->with('status', $count === 1 ? 'Der Eintrag ist gelöscht.' : "{$count} Einträge sind gelöscht.");
    }

    private function search(mixed $input): string
    {
        return is_string($input) ? mb_substr(trim($input), 0, 100) : '';
    }

    /** @return Builder<PlayerLogin> */
    private function matching(string $search): Builder
    {
        $pattern = addcslashes($search, '%_\\').'%';

        return PlayerLogin::whereNotNull('ip')
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('ip', 'like', $pattern)
                ->orWhereRelation('user', 'name', 'like', $pattern)));
    }
}
