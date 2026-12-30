<?php

use App\Http\Middleware\EnterWorld;
use App\Http\Middleware\RecordVisitor;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\StartGameSession;
use App\Http\Middleware\TrackPlayer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Ganz außen, damit auch Fehlerseiten die Sicherheitsangaben bekommen.
        $middleware->web(prepend: [SecurityHeaders::class], replace: [StartSession::class => StartGameSession::class]);
        $middleware->web(append: [
            // Meldet nach einer Passwortänderung alle anderen Geräte ab.
            AuthenticateSession::class,
            RecordVisitor::class,
            TrackPlayer::class,
            EnterWorld::class,
            'throttle:general',
        ]);

        // Kein Geheimnis. Unverschlüsselt können es auch Fehlerseiten lesen.
        $middleware->encryptCookies(except: ['theme']);

        // Auf dem echten Server nur Anfragen für die eigene Domain annehmen,
        // sonst ließen sich Links in E-Mails fälschen.
        $middleware->trustHosts();

        $middleware->alias(['role' => RequireRole::class, 'world' => EnterWorld::class]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
