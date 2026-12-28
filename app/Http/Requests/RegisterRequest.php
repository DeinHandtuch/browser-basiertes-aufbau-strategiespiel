<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => self::nameRules(),
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique('users')],
            // bcrypt wertet höchstens 72 Zeichen aus
            'password' => ['bail', 'required', 'string', 'confirmed', 'max:72', Password::min(10)],
        ];
    }

    /**
     * Gelten auch, wenn die Spielleitung einen Namen ändert.
     *
     * @return array<int, mixed>
     */
    public static function nameRules(): array
    {
        return [
            'bail', 'required', 'string', 'min:3', 'max:20',
            // Buchstaben und Ziffern, dazwischen einzelne Leerzeichen, _ oder -
            'regex:/\A[\p{L}\p{N}]+(?:[ _-][\p{L}\p{N}]+)*\z/u',
            function (string $attribute, string $value, callable $fail): void {
                if (in_array(Str::lower($value), config('game.security.reserved_names'), true)) {
                    $fail('Dieser Name ist reserviert.');
                }
            },
            Rule::unique('users'),
        ];
    }

    /** @return array<string, string> */
    public static function nameMessages(): array
    {
        return [
            'name.regex' => 'Erlaubt sind Buchstaben und Ziffern, dazwischen einzelne Leerzeichen, Binde- oder Unterstriche.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::nameMessages();
    }
}
