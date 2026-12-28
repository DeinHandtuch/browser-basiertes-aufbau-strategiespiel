<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Heller oder dunkler Modus, gemerkt in einem Cookie. */
class ThemeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['theme' => ['required', 'string', 'in:light,dark']]);

        return back()->withCookie(cookie()->forever('theme', $data['theme']));
    }
}
