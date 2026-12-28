<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    /** Wer nicht zur Spielleitung gehört, erfährt nicht einmal, dass es die Seite gibt. */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        abort_unless($request->user()->role->rank() >= UserRole::from($role)->rank(), 404);

        return $next($request);
    }
}
