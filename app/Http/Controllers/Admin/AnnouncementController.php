<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Announcement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Rundmeldungen schreiben und zurückziehen, nur für Admins. */
class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements', [
            'announcements' => Announcement::latest('id')->simplePaginate(config('game.social.per_page')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['bail', 'required', 'string', 'max:80'],
            'body' => ['bail', 'required', 'string', 'max:'.config('game.social.max_text')],
        ], attributes: ['subject' => 'Betreff', 'body' => 'Text']);

        DB::transaction(function () use ($request, $data): void {
            Announcement::forceCreate([...$data, 'user_id' => $request->user()->id]);
            AdminAction::log($request->user(), 'announce', null, $data['subject']);
        });

        return redirect()->route('admin.announcements')->with('status', 'Die Rundmeldung ist verschickt.');
    }

    public function destroy(Request $request, int $announcement): RedirectResponse
    {
        DB::transaction(function () use ($request, $announcement): void {
            $old = Announcement::findOrFail($announcement);
            $old->delete();
            AdminAction::log($request->user(), 'announce', null, "Zurückgezogen: {$old->subject}");
        });

        return redirect()->route('admin.announcements')->with('status', 'Die Rundmeldung ist zurückgezogen.');
    }
}
