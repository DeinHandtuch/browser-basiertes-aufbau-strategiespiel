<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Moderation\AccountDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        return view('account.show', [
            'user' => $request->user(),
            'blocked' => $request->user()->blocked()->orderBy('name')->get(['users.id', 'name']),
        ]);
    }

    public function destroy(Request $request, AccountDeletion $deletion): RedirectResponse
    {
        $request->validate(['password' => ['bail', 'required', 'string', 'max:255', 'current_password']]);
        $deletion->delete($request->user());

        Auth::guard('web')->forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Dein Konto ist gelöscht.');
    }

    public function block(Request $request, int $user): RedirectResponse
    {
        $target = User::findOrFail($user);
        abort_if($target->is($request->user()), 404);
        DB::table('user_blocks')->insertOrIgnore(['user_id' => $request->user()->id, 'blocked_id' => $target->id]);

        return redirect()->route('player', $user)->with('status', "{$target->name} ist blockiert.");
    }

    public function unblock(Request $request, int $user): RedirectResponse
    {
        DB::table('user_blocks')->where('user_id', $request->user()->id)->where('blocked_id', $user)->delete();

        return back()->with('status', 'Die Blockierung ist aufgehoben.');
    }
}
