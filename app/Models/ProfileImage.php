<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Profilbild eines Spielers in einer Welt, geprüft von App\Support\ImageCleaner.
 *
 * @property int $id
 * @property int $world_player_id
 * @property string $mime
 * @property string $version ändert sich mit dem Bild, damit Browser kein altes zeigen
 * @property string $data
 */
class ProfileImage extends Model
{
    public $timestamps = false;

    public function url(): string
    {
        return route('profile.image', [$this->id, 'v' => $this->version]);
    }
}
