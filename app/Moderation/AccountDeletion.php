<?php

namespace App\Moderation;

use App\Enums\UserRole;
use App\Exceptions\GameRuleException;
use App\Game\Trade\Market;
use App\Game\VillageAction;
use App\Models\TribeMember;
use App\Models\User;
use App\Models\Village;
use App\Social\Tribes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Löscht ein Konto. Die Dörfer bleiben als verlassene Dörfer auf der Karte. */
class AccountDeletion
{
    public function __construct(
        private readonly VillageAction $action,
        private readonly Market $market,
        private readonly Tribes $tribes,
    ) {}

    public function delete(User $user): void
    {
        if ($user->role !== UserRole::Player) {
            throw new GameRuleException('Gib zuerst dein Amt in der Spielleitung ab.');
        }

        $ids = $user->allVillages()->orderBy('id')->pluck('id')->all();
        if ($ids === []) {
            DB::transaction(fn () => $this->erase($user), 3);

            return;
        }

        $this->action->run($user, $ids[0], function (Village $first, CarbonImmutable $now, Collection $villages) use ($user): void {
            // Kam gerade noch ein Dorf dazu, wäre es nicht gesperrt.
            if ($user->allVillages()->count() !== $villages->where('user_id', $user->id)->count()) {
                throw new GameRuleException('Deine Dörfer haben sich gerade geändert. Bitte versuche es noch einmal.');
            }
            foreach ($villages->where('user_id', $user->id) as $village) {
                if (! $village->is($first)) {
                    $village->settle($now);
                }
                $this->market->withdrawAll($village);
                $village->user_id = null;
                // Im Namen könnte der Spielername stecken.
                $village->name = config('game.world.abandoned.name');
                $village->save();
            }
            $this->erase($user);
        }, $ids, acrossWorlds: true);
    }

    private function erase(User $user): void
    {
        $this->leaveTribes($user);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->delete();
    }

    private function leaveTribes(User $user): void
    {
        foreach (TribeMember::where('user_id', $user->id)->with('tribe')->orderBy('tribe_id')->get() as $me) {
            $this->tribes->depart($me);
        }
    }
}
