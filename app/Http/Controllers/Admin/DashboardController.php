<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EventStatus;
use App\Enums\FlagStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\ContentReport;
use App\Models\GameEvent;
use App\Models\MultiAccountFlag;
use App\Models\User;
use App\Models\Village;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    use DeletesSelection;

    public function index(): View
    {
        // Etwas Rückstand ist normal, der Worker schaut zweimal pro Sekunde nach.
        $oldest = GameEvent::due(now()->subSeconds(30))->first();

        return view('admin.dashboard', [
            'stats' => [
                'Spieler' => User::count(),
                'In den letzten 24 Stunden aktiv' => User::where('last_active_at', '>', now()->subDay())->count(),
                'Neu in den letzten 7 Tagen' => User::where('created_at', '>', now()->subWeek())->count(),
                'Gerade gesperrt' => User::where('banned_until', '>', now())->count(),
                'Dörfer von Spielern' => Village::whereNotNull('user_id')->count(),
                'Verlassene Dörfer' => Village::whereNull('user_id')->count(),
            ],
            'openReports' => ContentReport::whereNull('handled_at')->count(),
            'openFlags' => MultiAccountFlag::where('status', FlagStatus::Open)->count(),
            'waitingSince' => $oldest?->due_at,
            'failed' => GameEvent::where('status', EventStatus::Failed)->latest('id')->limit(20)->get(),
        ]);
    }

    public function log(): View
    {
        return view('admin.log', [
            'actions' => AdminAction::with(['user:id,name', 'target:id,name'])->latest('id')->simplePaginate(config('game.social.per_page')),
            'newest' => AdminAction::max('id'),
        ]);
    }

    public function destroyLog(Request $request): RedirectResponse
    {
        $count = $this->deleteSelection($request, AdminAction::query());

        return redirect()->route('admin.log')->with('status', $count === 1 ? 'Der Eintrag ist gelöscht.' : "{$count} Einträge sind gelöscht.");
    }

    /** Startet ein gescheitertes Ereignis neu, nachdem die Ursache behoben ist. */
    public function retry(Request $request, int $event): RedirectResponse
    {
        // Neue Zeit kurz in der Zukunft: Die Dörfer sind über die alte längst hinaus abgerechnet.
        $changed = GameEvent::whereKey($event)->where('status', EventStatus::Failed)
            ->update(['status' => EventStatus::Pending, 'attempts' => 0, 'due_at' => now()->addSeconds(3)->format('Y-m-d H:i:s.v')]);
        if ($changed) {
            AdminAction::log($request->user(), 'retry', null, "Ereignis {$event}");
        }

        return redirect()->route('admin')->with('status', $changed ? 'Das Ereignis läuft in wenigen Sekunden noch einmal.' : 'Dieses Ereignis ist nicht mehr gescheitert.');
    }
}
