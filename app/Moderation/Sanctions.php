<?php

namespace App\Moderation;

use App\Enums\UserRole;
use App\Exceptions\GameRuleException;
use App\Models\AdminAction;
use App\Models\User;
use App\Models\WorldPlayer;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Eingriffe der Spielleitung. Jeder landet im Protokoll. */
class Sanctions
{
    /** Späteste Zeit, die alle Datenbankversionen in timestamp speichern können */
    private const string FOREVER = '2037-12-31 00:00:00';

    /** @param  int  $days  0 = dauerhaft */
    public function ban(User $by, User $target, int $days, string $reason): void
    {
        $this->mustOutrank($by, $target);

        DB::transaction(function () use ($by, $target, $days, $reason): void {
            $target->forceFill([
                'banned_until' => $days === 0 ? CarbonImmutable::parse(self::FOREVER) : now()->addDays($days),
                'ban_reason' => $reason,
                // Macht "Angemeldet bleiben" auf allen Geräten ungültig.
                'remember_token' => null,
            ])->save();
            AdminAction::log($by, 'ban', $target, ($days === 0 ? 'dauerhaft' : "{$days} Tage").": {$reason}");
        });
    }

    public function unban(User $by, User $target): void
    {
        $this->mustOutrank($by, $target);

        DB::transaction(function () use ($by, $target): void {
            $target->forceFill(['banned_until' => null, 'ban_reason' => null])->save();
            AdminAction::log($by, 'unban', $target);
        });
    }

    public function rename(User $by, User $target, string $name): void
    {
        $this->mustOutrank($by, $target);
        $old = $target->name;

        try {
            DB::transaction(function () use ($by, $target, $name, $old): void {
                $target->forceFill(['name' => $name])->save();
                AdminAction::log($by, 'rename', $target, "{$old} heißt jetzt {$name}");
            });
        } catch (UniqueConstraintViolationException) {
            throw new GameRuleException('Dieser Name ist schon vergeben.');
        }
    }

    /** Entfernt Text und Bild eines Profils. */
    public function clearProfile(User $by, User $target, WorldPlayer $profile): void
    {
        $this->mustOutrank($by, $target);

        DB::transaction(function () use ($by, $target, $profile): void {
            $profile->image()->delete();
            $profile->forceFill(['description' => null])->save();
            AdminAction::log($by, 'profile', $target, $profile->world->name);
        });
    }

    /** @param  User|null  $by  null = Befehlszeile */
    public function changeRole(?User $by, User $target, UserRole $role): void
    {
        DB::transaction(function () use ($by, $target, $role): void {
            // Alle Admins sperren: Zwei dürfen sich nicht gleichzeitig herabstufen.
            $admins = User::where('role', UserRole::Admin)->lockForUpdate()->pluck('id');
            if ($role !== UserRole::Admin && $admins->all() === [$target->id]) {
                throw new GameRuleException('Es muss mindestens einen Admin geben.');
            }
            $old = $target->role;
            $target->forceFill(['role' => $role])->save();
            AdminAction::log($by, 'role', $target, "{$old->label()} → {$role->label()}");
        });
    }

    public static function isForever(CarbonImmutable $until): bool
    {
        return $until->year >= 2037;
    }

    /** Niemand geht gegen sich selbst oder Gleichgestellte vor. */
    private function mustOutrank(User $by, User $target): void
    {
        if ($by->role->rank() <= $target->role->rank()) {
            throw new GameRuleException('Gegen dieses Konto darfst du nicht vorgehen.');
        }
    }
}
