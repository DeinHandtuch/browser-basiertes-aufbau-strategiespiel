<?php

namespace Tests;

use App\Game\Worlds;
use App\Models\User;
use App\Models\WorldPlayer;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Anfängerschutz in der aktuellen Welt. */
    protected function protect(User $user, mixed $until): void
    {
        WorldPlayer::upsert([['world_id' => app(Worlds::class)->id(), 'user_id' => $user->id, 'protected_until' => $until]], ['user_id', 'world_id'], ['protected_until']);
    }
}
