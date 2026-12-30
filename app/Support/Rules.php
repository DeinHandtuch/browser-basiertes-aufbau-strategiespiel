<?php

namespace App\Support;

/** Prüfregeln, die mehrere Formulare brauchen. */
class Rules
{
    /** Buchstaben und Ziffern, dazwischen einzelne Leer- oder Satzzeichen. */
    public static function plainName(): string
    {
        return "regex:/\\A[\\p{L}\\p{N}]+(?:[ _.'-]{1,2}[\\p{L}\\p{N}]+)*\\z/u";
    }

    /**
     * Alles Sichtbare: Buchstaben, Ziffern, Satz- und Sonderzeichen, Emojis.
     *
     * Verboten bleiben Steuerzeichen, unsichtbare und leer aussehende Zeichen und
     * solche, die die Schreibrichtung umdrehen. Damit ließen sich Namen vortäuschen
     * oder Seiten durcheinanderbringen. Akzente dürfen sich nicht hoch stapeln.
     */
    public static function anyName(): string
    {
        $blank = '\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}';
        // Verbindet mehrere Emojis zu einem, sonst unsichtbar
        $joiner = '(?<=[\p{S}\x{FE0F}])\x{200D}(?=\p{S})';

        return "regex:/\\A(?:(?![{$blank}])[\\p{L}\\p{N}\\p{P}\\p{S} ]\\p{M}{0,2}|{$joiner})+\\z/u";
    }
}
