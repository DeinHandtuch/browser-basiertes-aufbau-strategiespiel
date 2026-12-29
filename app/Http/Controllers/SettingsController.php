<?php

namespace App\Http\Controllers;

use App\Enums\Hotkey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use Illuminate\View\View;

/** Tasten und Anzeige, gelten für das Konto in allen Welten. */
class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.settings', ['user' => $request->user(), 'hotkeys' => $request->user()->hotkeys()]);
    }

    /** Blendet den Hinweis auf den Anfängerschutz aus. Zurück kommt er über die Einstellungen. */
    public function protection(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->settings = [...$user->settings ?? [], 'hide_protection' => true];
        $user->save();

        return back();
    }

    public function update(Request $request): RedirectResponse
    {
        $names = array_column(Hotkey::cases(), 'value');
        $data = Validator::make($request->all(), [
            'hotkeys' => ['bail', 'required', 'array:'.implode(',', $names)],
            'hotkeys.*' => ['bail', 'nullable', 'string', 'regex:/^[a-zäöüß0-9←→↑↓]$/iu'],
            'day_night' => ['nullable', 'boolean'],
            'show_protection' => ['nullable', 'boolean'],
            'theme' => ['nullable', 'string', 'in:light,dark'],
        ], ['hotkeys.*.regex' => 'Erlaubt sind ein Buchstabe, eine Ziffer oder eine Pfeiltaste.'])
            ->after(function (ValidatorInstance $validator) use ($request): void {
                $used = [];
                foreach ((array) $request->input('hotkeys') as $name => $key) {
                    $key = is_string($key) ? mb_strtolower($key) : '';
                    if ($key !== '' && in_array($key, $used, true)) {
                        $validator->errors()->add("hotkeys.{$name}", 'Diese Taste ist schon vergeben.');
                    }
                    $used[] = $key;
                }
            })->validate();

        $user = $request->user();
        $user->settings = [
            ...$user->settings ?? [],
            // Ein leeres Feld schaltet die Taste ab.
            'hotkeys' => $request->boolean('reset') ? [] : array_map(fn (?string $key): string => mb_strtolower((string) $key), $data['hotkeys']),
            'day_night' => $request->boolean('day_night'),
            'hide_protection' => ! $request->boolean('show_protection'),
        ];
        $user->save();

        $response = redirect()->route('settings')->with('status', 'Deine Einstellungen sind gespeichert.');

        // Als Cookie, damit es auch vor dem Anmelden gilt. Fehlt, wenn der Regler nicht bewegt wurde.
        return isset($data['theme']) ? $response->withCookie(cookie()->forever('theme', $data['theme'])) : $response;
    }
}
