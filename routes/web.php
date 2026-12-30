<?php

use App\Enums\ReportSubject;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\CaseController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PlayerController;
use App\Http\Controllers\Admin\TestVillageController;
use App\Http\Controllers\Admin\WorldController as AdminWorldController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ConstructionController;
use App\Http\Controllers\ContentReportController;
use App\Http\Controllers\DefeatController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MovementController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\TribeController;
use App\Http\Controllers\TroopController;
use App\Http\Controllers\VillageController;
use App\Http\Controllers\WorldController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WorldController::class, 'index'])->name('home');
Route::redirect('/welten', '/');

Route::get('/impressum', [LegalController::class, 'imprint'])->name('imprint');
Route::get('/datenschutz', [LegalController::class, 'privacy'])->name('privacy');

Route::middleware('guest')->group(function (): void {
    Route::get('/registrieren', [RegisterController::class, 'create'])->name('register');
    Route::post('/registrieren', [RegisterController::class, 'store'])->middleware('throttle:register');

    Route::get('/anmelden', [LoginController::class, 'create'])->name('login');
    Route::post('/anmelden', [LoginController::class, 'store'])->middleware('throttle:login');

    Route::get('/passwort-vergessen', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/passwort-vergessen', [PasswordResetController::class, 'email'])->middleware('throttle:mail')->name('password.email');
    Route::get('/passwort-neu/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/passwort-neu', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/abmelden', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email-bestaetigen', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email-bestaetigen/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware('signed')->name('verification.verify');
    Route::post('/email-bestaetigen', [EmailVerificationController::class, 'send'])->middleware('throttle:mail')->name('verification.send');

    Route::get('/passwort-bestaetigen', [ConfirmPasswordController::class, 'create'])->name('password.confirm');
    Route::post('/passwort-bestaetigen', [ConfirmPasswordController::class, 'store'])->middleware('throttle:login');
    Route::get('/konto', [AccountController::class, 'show'])->name('account');
    Route::get('/einstellungen', [SettingsController::class, 'edit'])->name('settings');
    Route::post('/einstellungen', [SettingsController::class, 'update'])->middleware('throttle:write')->name('settings.update');
    Route::post('/einstellungen/anfaengerschutz', [SettingsController::class, 'protection'])->name('settings.protection');
    Route::post('/konto/loeschen', [AccountController::class, 'destroy'])->middleware('throttle:login')->name('account.destroy');

    Route::get('/rundmeldungen', [AnnouncementController::class, 'index'])->name('announcements');
    Route::post('/rundmeldungen/{announcement}/gelesen', [AnnouncementController::class, 'read'])->whereNumber('announcement')->name('announcements.read');

    // Spielleitung. Die Rolle wird vor der Passwortabfrage geprüft.
    Route::middleware(['verified', 'role:moderator', 'password.confirm'])->prefix('verwaltung')->whereNumber(['user', 'report', 'flag', 'event'])->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('admin');
        Route::get('/protokoll', [DashboardController::class, 'log'])->name('admin.log');
        Route::get('/spieler', [PlayerController::class, 'index'])->name('admin.players');
        Route::get('/spieler/{user}', [PlayerController::class, 'show'])->name('admin.player');
        Route::post('/spieler/{user}/sperren', [PlayerController::class, 'ban'])->name('admin.ban');
        Route::post('/spieler/{user}/entsperren', [PlayerController::class, 'unban'])->name('admin.unban');
        Route::post('/spieler/{user}/umbenennen', [PlayerController::class, 'rename'])->name('admin.rename');
        Route::post('/spieler/{user}/profil/{world}/leeren', [PlayerController::class, 'clearProfile'])->whereNumber('world')->name('admin.profile.clear');
        Route::get('/meldungen', [CaseController::class, 'reports'])->name('admin.reports');
        Route::post('/meldungen/loeschen', [CaseController::class, 'destroy'])->middleware('role:admin')->name('admin.reports.destroy');
        Route::post('/meldungen/{report}/erledigt', [CaseController::class, 'handle'])->name('admin.reports.handle');
        Route::post('/meldungen/{report}/loeschen', [CaseController::class, 'remove'])->name('admin.reports.remove');
        Route::get('/mehrfachkonten', [CaseController::class, 'flags'])->name('admin.flags');
        Route::post('/mehrfachkonten/{flag}', [CaseController::class, 'decide'])->name('admin.flags.decide');

        Route::middleware('role:admin')->group(function (): void {
            Route::post('/protokoll/loeschen', [DashboardController::class, 'destroyLog'])->name('admin.log.destroy');
            Route::get('/zugriffe', [AccessController::class, 'index'])->name('admin.access');
            Route::post('/zugriffe/loeschen', [AccessController::class, 'destroy'])->name('admin.access.destroy');
            Route::get('/welten', [AdminWorldController::class, 'index'])->name('admin.worlds');
            Route::post('/welten', [AdminWorldController::class, 'store'])->name('admin.worlds.store');
            Route::post('/welten/{world}', [AdminWorldController::class, 'update'])->whereNumber('world')->name('admin.worlds.update');
            Route::post('/welten/{world}/ziel', [AdminWorldController::class, 'goal'])->whereNumber('world')->name('admin.worlds.goal');
            Route::post('/welten/{world}/loeschen', [AdminWorldController::class, 'destroy'])->whereNumber('world')->name('admin.worlds.destroy');
            Route::get('/rundmeldungen', [AdminAnnouncementController::class, 'index'])->name('admin.announcements');
            Route::post('/rundmeldungen', [AdminAnnouncementController::class, 'store'])->middleware('throttle:write')->name('admin.announcements.store');
            Route::post('/rundmeldungen/{announcement}/loeschen', [AdminAnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('admin.announcements.destroy');
            Route::post('/spieler/{user}/rolle', [PlayerController::class, 'role'])->name('admin.role');
            Route::post('/ereignis/{event}/wiederholen', [DashboardController::class, 'retry'])->name('admin.retry');
        });
    });

    // Alles unterhalb von hier gehört zum Spiel und verlangt eine bestätigte Adresse.
    Route::middleware('verified')->group(function (): void {
        Route::get('/profilbild/{image}', [ProfileController::class, 'image'])->whereNumber('image')->name('profile.image');
        Route::get('/welten/{world}', [WorldController::class, 'show'])->whereNumber('world')->name('worlds.show');
        Route::post('/welten/{world}', [WorldController::class, 'enter'])->whereNumber('world')->name('worlds.enter');
        Route::get('/welten/{world}/niederlage', [DefeatController::class, 'show'])->whereNumber('world')->name('defeat');
        Route::post('/welten/{world}/neustart', [DefeatController::class, 'restart'])->whereNumber('world')->name('defeat.restart');
        Route::post('/welten/{world}/verlassen', [DefeatController::class, 'leave'])->whereNumber('world')->name('defeat.leave');
    });

    Route::middleware(['verified', 'world:required'])->prefix('spiel')->group(function (): void {
        Route::get('/', [VillageController::class, 'index'])->name('game');
        Route::get('/neues', LiveController::class)->withoutMiddleware('throttle:general')->middleware('throttle:live')->name('live');
        Route::get('/doerfer', [VillageController::class, 'overview'])->name('villages');
        Route::post('/testdorf', TestVillageController::class)->middleware(['role:admin', 'throttle:write'])->name('villages.test');
        Route::get('/profil', [ProfileController::class, 'edit'])->name('profile');
        Route::post('/profil', [ProfileController::class, 'update'])->middleware('throttle:write')->name('profile.update');
        Route::get('/dorf/{village}', [VillageController::class, 'show'])->whereNumber('village')->name('village.show');
        Route::get('/truppen', [TroopController::class, 'index'])->name('troops');
        Route::prefix('/dorf/{village}')->whereNumber(['village', 'target', 'movement', 'location', 'home'])->group(function (): void {
            Route::post('/umbenennen', [VillageController::class, 'rename'])->name('village.rename');
            Route::get('/gebaeude/{building}', [VillageController::class, 'building'])->name('village.building');
            Route::get('/truppen', [TroopController::class, 'show'])->name('troops.show');
            Route::post('/rekrutieren', [TroopController::class, 'recruit'])->name('troops.recruit');
            Route::post('/ausbildung/{order}/abbrechen', [TroopController::class, 'cancel'])->whereNumber('order')->name('troops.cancel');
            Route::post('/entlassen', [TroopController::class, 'disband'])->name('troops.disband');
            Route::get('/senden/{target}', [MovementController::class, 'create'])->name('movements.create');
            Route::post('/senden/{target}', [MovementController::class, 'store'])->name('movements.store');
            Route::post('/bewegung/{movement}/zurueckrufen', [MovementController::class, 'recall'])->name('movements.recall');
            Route::get('/markt', [MarketController::class, 'show'])->name('market.show');
            Route::post('/markt/senden', [MarketController::class, 'send'])->name('market.send');
            Route::post('/markt/anbieten', [MarketController::class, 'offer'])->name('market.offer');
            Route::post('/markt/angebot/{offer}/annehmen', [MarketController::class, 'accept'])->whereNumber('offer')->name('market.accept');
            Route::post('/markt/angebot/{offer}/zuruecknehmen', [MarketController::class, 'withdraw'])->whereNumber('offer')->name('market.withdraw');
            Route::post('/heimschicken/{location}/{home}', [MovementController::class, 'withdraw'])->name('movements.withdraw');
        });

        Route::get('/berichte', [ReportController::class, 'index'])->name('reports.index');
        Route::post('/berichte/loeschen', [ReportController::class, 'destroyMany'])->name('reports.destroyMany');
        Route::post('/berichte/gelesen', [ReportController::class, 'readAll'])->name('reports.read');
        Route::get('/berichte/{report}', [ReportController::class, 'show'])->whereNumber('report')->name('reports.show');
        Route::post('/berichte/{report}/loeschen', [ReportController::class, 'destroy'])->whereNumber('report')->name('reports.destroy');

        Route::get('/markt', [MarketController::class, 'index'])->name('market');

        Route::get('/simulator', SimulatorController::class)->name('simulator');

        Route::get('/rangliste', [RankingController::class, 'players'])->name('ranking');
        Route::get('/rangliste/staemme', [RankingController::class, 'tribes'])->name('ranking.tribes');
        Route::get('/spieler/{user}', [RankingController::class, 'player'])->whereNumber('user')->name('player');
        Route::post('/spieler/{user}/blockieren', [AccountController::class, 'block'])->whereNumber('user')->name('account.block');
        Route::post('/spieler/{user}/freigeben', [AccountController::class, 'unblock'])->whereNumber('user')->name('account.unblock');
        Route::get('/melden/{type}/{id}', [ContentReportController::class, 'create'])->whereIn('type', ReportSubject::cases())->whereNumber('id')->name('content-report');
        Route::post('/melden/{type}/{id}', [ContentReportController::class, 'store'])->whereIn('type', ReportSubject::cases())->whereNumber('id')->middleware('throttle:write');

        Route::prefix('/nachrichten')->whereNumber('conversation')->group(function (): void {
            Route::get('/', [MessageController::class, 'index'])->name('messages');
            Route::get('/neu', [MessageController::class, 'create'])->name('messages.create');
            Route::post('/', [MessageController::class, 'store'])->middleware(['throttle:write', 'throttle:conversation'])->name('messages.store');
            Route::get('/{conversation}', [MessageController::class, 'show'])->name('messages.show');
            Route::post('/{conversation}', [MessageController::class, 'reply'])->middleware('throttle:write')->name('messages.reply');
            Route::post('/{conversation}/loeschen', [MessageController::class, 'destroy'])->name('messages.destroy');
        });

        Route::prefix('/stamm')->whereNumber(['tribe', 'invitation', 'user', 'thread', 'post'])->group(function (): void {
            Route::get('/', [TribeController::class, 'index'])->name('tribe');
            Route::get('/{tribe}', [TribeController::class, 'show'])->name('tribe.show');
            Route::post('/gruenden', [TribeController::class, 'store'])->middleware('throttle:write')->name('tribe.store');
            Route::post('/profil', [TribeController::class, 'update'])->name('tribe.update');
            Route::post('/verlassen', [TribeController::class, 'leave'])->name('tribe.leave');
            Route::post('/aufloesen', [TribeController::class, 'dissolve'])->name('tribe.dissolve');
            Route::post('/einladen', [TribeController::class, 'invite'])->middleware('throttle:write')->name('tribe.invite');
            Route::post('/einladung/{invitation}/zuruecknehmen', [TribeController::class, 'revoke'])->name('tribe.revoke');
            Route::post('/einladung/{invitation}/annehmen', [TribeController::class, 'accept'])->name('tribe.accept');
            Route::post('/einladung/{invitation}/ablehnen', [TribeController::class, 'decline'])->name('tribe.decline');
            Route::post('/mitglied/{user}/rolle', [TribeController::class, 'role'])->name('tribe.role');
            Route::post('/mitglied/{user}/entfernen', [TribeController::class, 'remove'])->name('tribe.remove');

            Route::get('/forum', [ForumController::class, 'index'])->name('forum');
            Route::get('/forum/neu', [ForumController::class, 'create'])->name('forum.create');
            Route::post('/forum', [ForumController::class, 'store'])->middleware('throttle:write')->name('forum.store');
            Route::get('/forum/{thread}', [ForumController::class, 'show'])->name('forum.show');
            Route::post('/forum/{thread}', [ForumController::class, 'reply'])->middleware('throttle:write')->name('forum.reply');
            Route::post('/forum/{thread}/anpinnen', [ForumController::class, 'pin'])->name('forum.pin');
            Route::post('/forum/{thread}/schliessen', [ForumController::class, 'close'])->name('forum.close');
            Route::post('/forum/{thread}/loeschen', [ForumController::class, 'destroy'])->name('forum.destroy');
            Route::post('/forum/{thread}/beitrag/{post}/loeschen', [ForumController::class, 'destroyPost'])->name('forum.posts.destroy');
        });

        Route::get('/karte', [MapController::class, 'index'])->name('map');
        Route::get('/karte/doerfer', [MapController::class, 'villages'])->name('map.villages');
        Route::get('/karte/umkreis', [MapController::class, 'nearby'])->name('map.nearby');
        Route::get('/karte/dorf/{village}', [MapController::class, 'village'])->whereNumber('village')->name('map.village');
        Route::post('/dorf/{village}/bauen', [ConstructionController::class, 'store'])->whereNumber('village')->name('construction.store');
        Route::post('/dorf/{village}/bauauftrag/{order}/fertigstellen', [ConstructionController::class, 'finish'])->whereNumber(['village', 'order'])->name('construction.finish');
        Route::post('/dorf/{village}/bauauftrag/{order}/abbrechen', [ConstructionController::class, 'cancel'])->whereNumber(['village', 'order'])->name('construction.cancel');
    });
});
