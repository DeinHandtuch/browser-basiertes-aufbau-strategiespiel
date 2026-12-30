<?php

namespace App\Http\Middleware;

use App\Moderation\VisitorLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordVisitor
{
    public function __construct(private readonly VisitorLog $visitors) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Ein Fehler hier, etwa ein voller Datenträger, darf niemanden aussperren.
        if (! $request->routeIs('live')) {
            rescue(fn () => $this->visitors->record($request));
        }

        return $next($request);
    }
}
