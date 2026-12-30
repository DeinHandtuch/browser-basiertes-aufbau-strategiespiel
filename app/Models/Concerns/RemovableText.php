<?php

namespace App\Models\Concerns;

/**
 * Text, den die Spielleitung löschen kann. Der Eintrag selbst bleibt leer
 * stehen, damit die Unterhaltung verständlich ist. Spieler können keine leeren
 * Texte schreiben, deshalb ist die Bedeutung eindeutig.
 */
trait RemovableText
{
    public function isRemoved(): bool
    {
        return $this->body === '';
    }

    public function removeText(): void
    {
        $this->forceFill(['body' => ''])->save();
    }
}
