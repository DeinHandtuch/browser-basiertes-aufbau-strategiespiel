<?php

namespace App\Social;

use App\Enums\TribeRole;
use App\Exceptions\GameRuleException;
use App\Game\Worlds;
use App\Models\Tribe;
use App\Models\TribeInvitation;
use App\Models\TribeMember;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliedschaft und Rollen. Jede Änderung sperrt zuerst den Stamm und prüft
 * die Rechte danach: Sie können sich eben erst geändert haben.
 */
class Tribes
{
    public function __construct(private readonly Worlds $worlds) {}

    public function found(User $user, string $name, string $tag, ?string $description): Tribe
    {
        $this->worlds->current()->mustRun();
        try {
            return DB::transaction(function () use ($user, $name, $tag, $description): Tribe {
                $tribe = Tribe::forceCreate(['world_id' => $this->worlds->id(), 'name' => $name, 'tag' => $tag, 'description' => $description]);
                $this->join($tribe, $user, TribeRole::Leader);

                return $tribe;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new GameRuleException('Name oder Kürzel ist schon vergeben, oder du gehörst bereits einem Stamm an.');
        }
    }

    public function update(User $user, string $name, string $tag, ?string $description): void
    {
        try {
            $this->asLeader($user, fn (Tribe $tribe) => $tribe->forceFill(['name' => $name, 'tag' => $tag, 'description' => $description])->save());
        } catch (UniqueConstraintViolationException) {
            throw new GameRuleException('Name oder Kürzel ist schon vergeben.');
        }
    }

    public function invite(User $user, User $guest): void
    {
        $this->asManager($user, function (Tribe $tribe) use ($user, $guest): void {
            $problem = match (true) {
                $guest->hasBlocked($user) => 'Dieser Spieler nimmt keine Einladungen von dir an.',
                $tribe->members()->where('user_id', $guest->id)->exists() => 'Dieser Spieler gehört schon zu deinem Stamm.',
                $tribe->invitations()->where('user_id', $guest->id)->exists() => 'Dieser Spieler ist schon eingeladen.',
                $tribe->invitations()->count() >= config('game.social.tribe.max_invitations') => 'Es sind zu viele Einladungen offen. Nimm zuerst welche zurück.',
                default => null,
            };
            if ($problem !== null) {
                throw new GameRuleException($problem);
            }
            TribeInvitation::forceCreate(['tribe_id' => $tribe->id, 'user_id' => $guest->id]);
        });
    }

    public function revoke(User $user, int $invitationId): void
    {
        $this->asManager($user, fn (Tribe $tribe) => $tribe->invitations()->whereKey($invitationId)->delete());
    }

    public function accept(User $user, int $invitationId): Tribe
    {
        $this->worlds->current()->mustRun();
        $tribeId = TribeInvitation::where('user_id', $user->id)->whereKey($invitationId)
            ->whereRelation('tribe', 'world_id', $this->worlds->id())->value('tribe_id');

        try {
            return DB::transaction(function () use ($user, $invitationId, $tribeId): Tribe {
                $tribe = Tribe::lockForUpdate()->find($tribeId);
                // Unter der Sperre noch einmal: Sie könnte zurückgenommen sein.
                if ($tribe === null || $tribe->invitations()->whereKey($invitationId)->where('user_id', $user->id)->delete() === 0) {
                    throw new GameRuleException('Diese Einladung gilt nicht mehr.');
                }
                if ($tribe->members()->count() >= config('game.social.tribe.max_members')) {
                    throw new GameRuleException('Dieser Stamm ist voll.');
                }
                $this->join($tribe, $user, TribeRole::Member);

                return $tribe;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new GameRuleException('Verlasse zuerst deinen jetzigen Stamm.');
        }
    }

    public function decline(User $user, int $invitationId): void
    {
        TribeInvitation::where('user_id', $user->id)->whereKey($invitationId)->delete();
    }

    /** @return bool ob sich der Stamm damit aufgelöst hat */
    public function leave(User $user): bool
    {
        return $this->change($user, function (Tribe $tribe, TribeMember $me): bool {
            if ($tribe->members()->count() === 1) {
                $tribe->delete();

                return true;
            }
            if ($me->role->canLead() && $tribe->members()->where('role', TribeRole::Leader)->count() === 1) {
                throw new GameRuleException('Übertrage zuerst jemandem die Anführung.');
            }
            $me->delete();

            return false;
        });
    }

    /**
     * Austritt ohne Rückfrage, wenn jemand sein Konto löscht oder die Welt verlässt.
     * Ohne Anführung soll kein Stamm zurückbleiben: Der Rat oder das älteste
     * Mitglied rückt nach. Setzt eine laufende Transaktion voraus.
     */
    public function depart(TribeMember $me): void
    {
        $tribe = $me->tribe()->lockForUpdate()->first();
        $me->delete();

        $rest = $tribe->members()->orderBy('joined_at')->orderBy('id')->get();
        if ($rest->isEmpty()) {
            $tribe->delete();
        } elseif ($rest->doesntContain('role', TribeRole::Leader)) {
            $heir = $rest->firstWhere('role', TribeRole::Officer) ?? $rest->first();
            $heir->forceFill(['role' => TribeRole::Leader])->save();
        }
    }

    public function remove(User $user, int $memberUserId): void
    {
        $this->asManager($user, function (Tribe $tribe, TribeMember $me) use ($memberUserId): void {
            $member = $this->otherMember($tribe, $me, $memberUserId);
            // Der Rat darf nur einfache Mitglieder entfernen.
            if ($member->role->canManage() && ! $me->role->canLead()) {
                throw new GameRuleException('Das darf nur die Anführung.');
            }
            $member->delete();
        });
    }

    public function changeRole(User $user, int $memberUserId, TribeRole $role): void
    {
        $this->asLeader($user, function (Tribe $tribe, TribeMember $me) use ($memberUserId, $role): void {
            $member = $this->otherMember($tribe, $me, $memberUserId);
            $member->role = $role;
            $member->save();
        });
    }

    public function dissolve(User $user): void
    {
        $this->asLeader($user, fn (Tribe $tribe) => $tribe->delete());
    }

    private function join(Tribe $tribe, User $user, TribeRole $role): void
    {
        TribeMember::forceCreate(['world_id' => $tribe->world_id, 'tribe_id' => $tribe->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);
    }

    private function otherMember(Tribe $tribe, TribeMember $me, int $userId): TribeMember
    {
        $member = $tribe->members()->where('user_id', $userId)->first();
        if ($member === null || $member->is($me)) {
            throw new GameRuleException('Dieses Mitglied gibt es in deinem Stamm nicht.');
        }

        return $member;
    }

    private function asManager(User $user, Closure $action): mixed
    {
        return $this->change($user, function (Tribe $tribe, TribeMember $me) use ($action): mixed {
            abort_unless($me->role->canManage(), 403);

            return $action($tribe, $me);
        });
    }

    private function asLeader(User $user, Closure $action): mixed
    {
        return $this->change($user, function (Tribe $tribe, TribeMember $me) use ($action): mixed {
            abort_unless($me->role->canLead(), 403);

            return $action($tribe, $me);
        });
    }

    private function change(User $user, Closure $action): mixed
    {
        $this->worlds->current()->mustRun();
        $tribeId = TribeMember::where('user_id', $user->id)->where('world_id', $this->worlds->id())->value('tribe_id');

        return DB::transaction(function () use ($user, $tribeId, $action): mixed {
            $tribe = Tribe::lockForUpdate()->find($tribeId);
            $me = $tribe?->members()->where('user_id', $user->id)->first();
            if ($me === null) {
                throw new GameRuleException('Du gehörst keinem Stamm an.');
            }

            return $action($tribe, $me);
        }, 3);
    }
}
