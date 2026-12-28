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
}
