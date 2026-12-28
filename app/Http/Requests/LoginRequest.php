<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Prüft die Zugangsdaten und bremst wiederholte Fehlversuche.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $email = Str::lower($this->string('email')->value());
        $key = 'login:'.sha1($email.'|'.$this->ip());

        if (RateLimiter::tooManyAttempts($key, config('game.security.limits.login_attempts'))) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        // Vor der Prüfung zählen, damit parallele Anfragen das Limit nicht umgehen.
        RateLimiter::hit($key);

        if (! Auth::attempt(['email' => $email, 'password' => $this->input('password')], $this->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
    }
}
