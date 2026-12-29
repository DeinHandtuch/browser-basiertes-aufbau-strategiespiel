<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\GameRuleException;
use App\Game\VillageFounder;
use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Village;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Voll ausgebaute Dörfer zum Ausprobieren, nur für Admins. */
class TestVillageController extends Controller
{
    /** @throws GameRuleException wenn die Welt schon zu Ende ist */
    public function __invoke(Request $request, VillageFounder $founder): RedirectResponse
    {
        $village = DB::transaction(function () use ($request, $founder): Village {
            $village = $founder->foundTestVillage($request->user());
            AdminAction::log($request->user(), 'test', null, "Voll ausgebautes Dorf auf {$village->x}|{$village->y}");

            return $village;
        }, 3);

        return redirect()->route('village.show', $village->id)->with('status', 'Dein Testdorf ist fertig: alle Gebäude auf höchster Stufe, das Lager ist voll.');
    }
}
