<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->only(['name', 'email', 'password']));

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            // Zwei gleichzeitige Anfragen: Die Datenbank lässt nur eine zu.
            throw ValidationException::withMessages(['name' => 'Name oder E-Mail-Adresse ist bereits vergeben.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        // Verschickt die Bestätigungsmail. Fällt der Mailserver aus, bleibt das
        // Konto bestehen, und die Mail lässt sich erneut anfordern.
        rescue(fn () => event(new Registered($user)));

        return redirect()->route('verification.notice');
    }
}
