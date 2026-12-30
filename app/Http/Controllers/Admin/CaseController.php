<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FlagStatus;
use App\Exceptions\GameRuleException;
use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\ContentReport;
use App\Models\MultiAccountFlag;
use App\Moderation\Sanctions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Meldungen von Spielern und Hinweise auf Mehrfachkonten. */
class CaseController extends Controller
{
    use DeletesSelection;

    public function reports(Request $request): View
    {
        $done = $request->boolean('erledigt');

        return view('admin.reports', [
            'done' => $done,
            'reports' => ContentReport::with(['reporter:id,name', 'reported:id,name,role'])
                ->whereNull('handled_at', not: $done)->latest('id')
                ->simplePaginate(config('game.social.per_page'))->withQueryString(),
            'newest' => ContentReport::whereNull('handled_at', not: $done)->max('id'),
        ]);
    }

    /** Löscht die Meldungen selbst, auch solche gegen den Admin. Der gemeldete Text bleibt stehen. */
    public function destroy(Request $request): RedirectResponse
    {
        $done = $request->boolean('erledigt');
        $count = $this->deleteSelection($request, ContentReport::whereNull('handled_at', not: $done));
        if ($count > 0) {
            AdminAction::log($request->user(), 'report', null, $count === 1 ? 'Eine Meldung gelöscht' : "{$count} Meldungen gelöscht");
        }

        return redirect()->route('admin.reports', $done ? ['erledigt' => 1] : [])
            ->with('status', $count === 1 ? 'Die Meldung ist gelöscht.' : "{$count} Meldungen sind gelöscht.");
    }

    public function handle(Request $request, int $report): RedirectResponse
    {
        $report = ContentReport::with('reported')->findOrFail($report);
        $this->notOwnCase($request, $report->reported_id);
        if ($report->handled_at === null) {
            $report->forceFill(['handled_at' => now(), 'handled_by' => $request->user()->id])->save();
            AdminAction::log($request->user(), 'report', $report->reported, "Meldung {$report->id} erledigt");
        }

        return back()->with('status', 'Die Meldung ist erledigt.');
    }

    public function remove(Request $request, int $report, Sanctions $sanctions): RedirectResponse
    {
        $report = ContentReport::with('reported')->findOrFail($report);
        $sanctions->removeReported($request->user(), $report);

        return back()->with('status', "{$report->type->label()} gelöscht, die Meldung ist erledigt.");
    }

    public function flags(Request $request): View
    {
        $done = $request->boolean('erledigt');

        return view('admin.flags', [
            'done' => $done,
            'flags' => MultiAccountFlag::with(['userA:id,name,banned_until', 'userB:id,name,banned_until'])
                ->where('status', $done ? '<>' : '=', FlagStatus::Open)->orderByDesc('score')->orderBy('id')
                ->simplePaginate(config('game.social.per_page'))->withQueryString(),
        ]);
    }

    public function decide(Request $request, int $flag): RedirectResponse
    {
        $data = $request->validate(['status' => ['bail', 'required', 'string', Rule::enum(FlagStatus::class)]]);
        $flag = MultiAccountFlag::with(['userA', 'userB'])->findOrFail($flag);
        $this->notOwnCase($request, $flag->user_a_id, $flag->user_b_id);
        $status = FlagStatus::from($data['status']);
        $flag->forceFill(['status' => $status, 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        AdminAction::log($request->user(), 'flag', $flag->userA, "Mit {$flag->userB->name}: {$status->label()}");

        return back()->with('status', "Hinweis: {$status->label()}.");
    }

    private function notOwnCase(Request $request, ?int ...$involved): void
    {
        if (in_array($request->user()->id, $involved, true)) {
            throw new GameRuleException('Über Fälle, die dich selbst betreffen, muss jemand anderes entscheiden.');
        }
    }
}
