<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Zeigt die Texte aus resources/legal. Schreiben muss sie der Betreiber. */
class LegalController extends Controller
{
    public function imprint(): View
    {
        return $this->page('Impressum', 'impressum.txt');
    }

    public function privacy(): View
    {
        return $this->page('Datenschutz', 'datenschutz.txt');
    }

    private function page(string $title, string $file): View
    {
        $path = resource_path("legal/{$file}");

        return view('legal.show', ['title' => $title, 'text' => is_file($path) ? trim((string) file_get_contents($path)) : '']);
    }
}
