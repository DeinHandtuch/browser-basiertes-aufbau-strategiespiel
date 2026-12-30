<?php

namespace App\Moderation;

use App\Enums\UserRole;
use App\Exceptions\GameRuleException;
use App\Models\AdminAction;
use App\Models\ContentReport;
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

    /** @param  string|null  $part  "text" oder "image", ohne Angabe beides */
    public function clearProfile(User $by, User $target, WorldPlayer $profile, ?string $part = null): void
    {
        $this->mustOutrank($by, $target);

        DB::transaction(function () use ($by, $target, $profile, $part): void {
            if ($part !== 'text') {
                $profile->image()->delete();
            }
            if ($part !== 'image') {
                $profile->forceFill(['description' => null])->save();
            }
            $what = ['text' => 'Beschreibung', 'image' => 'Bild'][$part] ?? 'Beschreibung und Bild';
            AdminAction::log($by, 'profile', $target, "{$what} in {$profile->world->name}");
        });
    }

    /** Löscht den gemeldeten Text für alle und erledigt jede Meldung dazu. Die Kopie in der Meldung bleibt als Beleg. */
    public function removeReported(User $by, ContentReport $report): void
    {
        // Ist das Konto schon gelöscht, gibt es niemanden mehr, der höher stehen könnte.
        if ($report->reported !== null) {
            $this->mustOutrank($by, $report->reported);
        }

        DB::transaction(function () use ($by, $report): void {
            $item = $report->item() ?? throw new GameRuleException('Dieser Text ist schon gelöscht.');
            $item->removeText();
            ContentReport::where('type', $report->type)->where('reference_id', $report->reference_id)->whereNull('handled_at')
                ->update(['handled_at' => now(), 'handled_by' => $by->id]);
            AdminAction::log($by, 'remove', $report->reported, "{$report->type->label()}, Meldung {$report->id}");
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
