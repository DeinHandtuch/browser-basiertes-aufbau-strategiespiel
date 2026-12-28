<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('announcements', [
            'announcements' => Announcement::latest('id')->simplePaginate(config('game.social.per_page')),
        ]);
    }

    public function read(Request $request, int $announcement): RedirectResponse
    {
        $id = Announcement::findOrFail($announcement)->id;
        // Nur vorwärts: Ein alter Tab blendet nichts wieder ein.
        User::whereKey($request->user()->id)->where('seen_announcement_id', '<', $id)->toBase()->update(['seen_announcement_id' => $id]);

        return back();
    }
}
