<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        rescue(fn () => Password::sendResetLink(['email' => Str::lower($data['email'])]));

        // Immer dieselbe Antwort, damit niemand prüfen kann, welche Adressen existieren.
        return back()->with('status', 'Falls es ein Konto mit dieser Adresse gibt, ist jetzt eine E-Mail unterwegs.');
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->string('email')->value()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'max:72', PasswordRule::min(10)],
        ]);
        $data['email'] = Str::lower($data['email']);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->password = $password;
            // Macht "Angemeldet bleiben" auf allen Geräten ungültig.
            $user->setRememberToken(Str::random(60));
            $user->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            // Nicht verraten, ob Adresse oder Link falsch war.
            return back()->withInput(['email' => $data['email']])->withErrors(['email' => __('passwords.token')]);
        }

        return redirect()->route('login')->with('status', __($status));
    }
}
