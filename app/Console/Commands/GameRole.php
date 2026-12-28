<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Exceptions\GameRuleException;
use App\Models\User;
use App\Moderation\Sanctions;
use Illuminate\Console\Command;

class GameRole extends Command
{
    protected $signature = 'game:role {name : Spielername} {role : player, moderator oder admin}';

    protected $description = 'Ernennt Admins und Moderatoren';

    public function handle(Sanctions $sanctions): int
    {
        $user = User::where('name', $this->argument('name'))->first();
        $role = UserRole::tryFrom($this->argument('role'));
        if ($user === null || $role === null) {
            $this->error($user === null ? 'Diesen Spieler gibt es nicht.' : 'Mögliche Rollen: player, moderator, admin');

            return self::FAILURE;
        }

        try {
            $sanctions->changeRole(null, $user, $role);
        } catch (GameRuleException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("{$user->name}: {$role->label()}");

        return self::SUCCESS;
    }
}
