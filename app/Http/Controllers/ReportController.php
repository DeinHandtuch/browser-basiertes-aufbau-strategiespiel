<?php

namespace App\Http\Controllers;

use App\Game\Events\EventProcessor;
use App\Game\Worlds;
use App\Models\ReportRecipient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    private const int PER_PAGE = 20;

    public function index(Request $request, EventProcessor $events): View|RedirectResponse
    {
        $events->processDue(now(), waitSeconds: 1);

        $reports = $this->own($request->user())->with('report')
            ->join('reports', 'reports.id', '=', 'report_recipients.report_id')
            ->select('report_recipients.*')
            ->orderByDesc('reports.occurred_at')->orderByDesc('report_recipients.id')
            ->simplePaginate(self::PER_PAGE);

        // Die letzte Seite kann nach dem Löschen leer sein.
        if ($reports->isEmpty() && $reports->currentPage() > 1) {
            $request->session()->reflash();

            return redirect()->route('reports.index', ['page' => $reports->currentPage() - 1]);
        }

        return view('reports.index', [
            'reports' => $reports,
            'newest' => $this->own($request->user())->max('report_recipients.id'),
        ]);
    }

    public function show(Request $request, int $report): View
    {
        $recipient = $this->own($request->user())->with('report')->findOrFail($report);
        if ($recipient->read_at === null) {
            $recipient->read_at = now();
            $recipient->save();
        }

        return view('reports.show', ['recipient' => $recipient, 'data' => $recipient->visible()]);
    }

    public function destroy(Request $request, int $report): RedirectResponse
    {
        $this->own($request->user())->findOrFail($report)->forceFill(['deleted_at' => now()])->save();

        return redirect()->route('reports.index')->with('status', 'Der Bericht ist gelöscht.');
    }

    /** Löscht angekreuzte Berichte oder alle bis zum neuesten, den der Spieler gesehen hat. */
    public function destroyMany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'until' => ['nullable', 'integer', 'min:1'],
            'ids' => ['required_without:until', 'array', 'max:'.self::PER_PAGE],
            'ids.*' => ['integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ], ['ids.required_without' => 'Wähle zuerst Berichte aus.']);

        $reports = $this->own($request->user());
        isset($data['until']) ? $reports->where('report_recipients.id', '<=', $data['until']) : $reports->whereIn('report_recipients.id', $data['ids']);
        $count = $reports->update(['report_recipients.deleted_at' => now()]);

        return redirect()->route('reports.index', array_filter(['page' => $data['page'] ?? null]))
            ->with('status', $count === 1 ? 'Der Bericht ist gelöscht.' : "{$count} Berichte sind gelöscht.");
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->own($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('reports.index');
    }

    /** @return Builder<ReportRecipient> */
    private function own(User $user): Builder
    {
        return ReportRecipient::where('user_id', $user->id)->whereNull('report_recipients.deleted_at')
            ->whereRelation('report', 'world_id', app(Worlds::class)->id());
    }
}
