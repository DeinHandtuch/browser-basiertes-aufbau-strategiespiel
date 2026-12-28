<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Rundmeldung der Spielleitung an alle Spieler.
 *
 * @property int $id
 * @property string $subject
 * @property string $body
 * @property CarbonImmutable $created_at
 */
class Announcement extends Model
{
    const UPDATED_AT = null;
}
