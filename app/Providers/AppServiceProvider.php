<?php

namespace App\Providers;

use App\Game\Combat\CombatRules;
use App\Game\Construction;
use App\Game\Economy;
use App\Game\TroopRules;
use App\Game\Worlds;
use App\Moderation\LoginTracker;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Eine Funktion statt einer Zahl: Eine Anfrage kann Ereignisse mehrerer Welten abarbeiten.
        $speed = fn (): float => app(Worlds::class)->speed();
        $this->app->scoped(Worlds::class);

        // bind statt singleton: Tests dürfen die Balancing-Werte ändern.
        $this->app->bind(Economy::class, fn () => new Economy(
            config('game.economy.production.base'),
            config('game.economy.production.growth'),
            config('game.economy.storage.base'),
            config('game.economy.storage.growth'),
            fn (): float => app(Worlds::class)->productionSpeed(),
        ));
        $this->app->bind(TroopRules::class, fn () => new TroopRules(
            config('game.units'),
            config('game.troops'),
            $speed,
            fn (): float => app(Worlds::class)->troopSpeed(),
        ));
        $this->app->bind(CombatRules::class, fn () => new CombatRules(config('game.units'), config('game.combat')));
        $this->app->bind(Construction::class, fn () => new Construction(
            config('game.buildings'),
            config('game.construction'),
            $speed,
        ));
    }

    public function boot(): void
    {
        // Findet vergessene Felder und langsame Abfragen schon beim Entwickeln.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Gilt für Anmeldung, Registrierung und "Angemeldet bleiben".
        Event::listen(function (Login $event): void {
            app(LoginTracker::class)->record($event->user, request());
        });

        $limit = fn (string $name): int => config("game.security.limits.{$name}");
        $player = fn (Request $request): string => $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

        RateLimiter::for('general', fn (Request $request) => Limit::perMinute($limit('requests_per_minute'))->by($player($request)));
        RateLimiter::for('live', fn (Request $request) => Limit::perMinute($limit('live_per_minute'))->by($player($request)));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute($limit('logins_per_minute'))->by($request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perHour($limit('registrations_per_hour'))->by($request->ip()));
        RateLimiter::for('write', fn (Request $request) => Limit::perMinute($limit('writes_per_minute'))->by($player($request)));
        RateLimiter::for('conversation', fn (Request $request) => Limit::perHour($limit('conversations_per_hour'))->by($player($request)));
        RateLimiter::for('mail', fn (Request $request) => Limit::perMinute($limit('mails_per_minute'))->by($player($request)));
    }
}
