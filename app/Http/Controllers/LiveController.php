<?php

namespace App\Http\Controllers;

use App\Game\Events\EventProcessor;
use App\Game\LiveNews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Antwortet offenen Spielseiten, ob es Neues gibt. Läuft oft, also nur das Nötigste. */
class LiveController extends Controller
{
    public function __invoke(Request $request, EventProcessor $events, LiveNews $news): JsonResponse
    {
        // Die Sitzung ist abgelaufen, "Angemeldet bleiben" hat eine neue eröffnet.
        // Formulare der offenen Seite gelten nicht mehr, sie muss neu laden.
        abort_if(Auth::viaRemember(), 409);

        // Normalerweise ist der Worker schneller. Auf ihn wartet hier niemand.
        $events->processDue(now(), waitSeconds: 0);

        return response()->json($news->for($request->user()))->header('Cache-Control', 'no-store');
    }
}
