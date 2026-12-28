<?php

namespace App\Http\Controllers;

use App\Game\CurrentVillage;
use App\Game\Worlds;
use App\Models\ProfileImage;
use App\Models\WorldPlayer;
use App\Support\ImageCleaner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Das eigene Profil, in jeder Welt ein anderes. */
class ProfileController extends Controller
{
    public function __construct(private readonly CurrentVillage $current, private readonly Worlds $worlds) {}

    public function edit(Request $request): View
    {
        return view('player.edit', [
            'profile' => $this->mine($request),
            'world' => $this->worlds->current(),
            'maxText' => config('game.social.profile.max_text'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = config('game.social.profile');
        $wrongFile = "Das Bild muss ein PNG oder JPEG sein, höchstens {$rules['max_side']} x {$rules['max_side']} Pixel und {$rules['max_kilobytes']} KB groß.";
        $data = $request->validate([
            'description' => ['bail', 'nullable', 'string', "max:{$rules['max_text']}"],
            'image' => ['bail', 'nullable', 'file', "max:{$rules['max_kilobytes']}"],
        ], ['image.*' => $wrongFile], ['description' => 'Beschreibung']);

        $image = null;
        if ($request->hasFile('image')) {
            $image = ImageCleaner::clean($request->file('image')->getContent(), $rules['min_side'], $rules['max_side'])
                ?? throw ValidationException::withMessages(['image' => $wrongFile]);
        }

        $profile = $this->mine($request);
        DB::transaction(function () use ($request, $profile, $data, $image): void {
            WorldPlayer::whereKey($profile->id)->update(['description' => $data['description'] ?? null]);
            if ($image !== null) {
                $image['version'] = substr(hash('sha256', $image['data']), 0, 16);
                ProfileImage::upsert([['world_player_id' => $profile->id, ...$image]], ['world_player_id'], ['mime', 'version', 'data']);
            } elseif ($request->boolean('remove_image')) {
                ProfileImage::where('world_player_id', $profile->id)->delete();
            }
        }, 3);

        return redirect()->route('player', $request->user()->id)->with('status', 'Dein Profil ist gespeichert.');
    }

    public function image(int $image): Response
    {
        $image = ProfileImage::findOrFail($image);

        return response($image->data, 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }

    private function mine(Request $request): WorldPlayer
    {
        // Wer neu in der Welt ist, bekommt hier sein Dorf und damit den Eintrag.
        $this->current->get($request);

        return WorldPlayer::with(WorldPlayer::IMAGE)->where('user_id', $request->user()->id)
            ->where('world_id', $this->worlds->id())->firstOrFail();
    }
}
