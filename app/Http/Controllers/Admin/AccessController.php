<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlayerLogin;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** IP-Adressen und Browser der Spieler, nur für Admins. */
class AccessController extends Controller
{
    public function __invoke(Request $request): View
    {
        $input = $request->query('suche');
        $search = is_string($input) ? mb_substr(trim($input), 0, 100) : '';
        $pattern = addcslashes($search, '%_\\').'%';

        return view('admin.access', [
            'search' => $search,
            'logins' => PlayerLogin::with('user:id,name')->whereNotNull('ip')
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('ip', 'like', $pattern)
                    ->orWhereRelation('user', 'name', 'like', $pattern)))
                ->latest('seen_at')->latest('id')->simplePaginate(config('game.social.per_page'))->withQueryString(),
        ]);
    }
}
