<?php

namespace App\Moderation;

use App\Support\BrowserInfo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Schreibt jeden Besucher einmal am Tag in eine Tabelle im Ordner "besucher".
 *
 * Festgehalten wird nur, was der Browser bei jedem Aufruf von selbst mitschickt.
 * Das Gerät wird nicht zusätzlich ausgelesen, das ginge nur mit Einwilligung.
 */
class VisitorLog
{
    private const array COLUMNS = [
        'Datum', 'Uhrzeit', 'Fingerabdruck', 'IP-Adresse', 'Spieler', 'Browser', 'System', 'Gerät',
        'Sprachen', 'Kam von', 'Erste Seite', 'Browserkennung', 'Weitere Browserangaben',
    ];

    public function __construct(private readonly LoginTracker $logins) {}

    public function record(Request $request): void
    {
        if (! config('game.moderation.visitors.enabled')) {
            return;
        }

        $now = now()->timezone(config('game.world.display_timezone'));
        $day = $now->toDateString();
        $hints = implode(' ', array_filter([$request->header('Sec-CH-UA'), $request->header('Sec-CH-UA-Platform'), $request->header('Sec-CH-UA-Mobile')]));
        $network = $this->logins->network((string) $request->ip());
        $fingerprint = substr($this->logins->hash(implode('|', [$network, $request->userAgent(), $request->header('Accept-Language'), $hints])), 0, 16);
        $user = $request->user();

        // Der Normalfall: In dieser Sitzung heute schon eingetragen.
        $visit = "{$day}:{$fingerprint}:{$user?->id}";
        if ($request->session()->get('visit') === $visit) {
            return;
        }
        $request->session()->put('visit', $visit);

        // Programme ohne Cookies haben jedes Mal eine neue Sitzung.
        if (! Cache::add("visit:{$visit}", true, $now->copy()->endOfDay())) {
            return;
        }
        // Wer ständig die Kennung wechselt, soll die Datei nicht aufblähen.
        $perAddress = config('game.moderation.visitors.max_per_address');
        if (! RateLimiter::attempt("visits:{$day}:".$this->logins->hash($network), $perAddress, fn (): bool => true, 86_400)) {
            return;
        }

        $agent = BrowserInfo::from($request->userAgent());
        $this->write($day, [
            $now->format('d.m.Y'), $now->format('H:i:s'), $fingerprint, $request->ip(), $user?->name,
            $agent->browser, $agent->system, $agent->device,
            $request->header('Accept-Language'),
            // Ohne Suchbegriffe und Schlüssel, die in Adressen stecken können
            strtok((string) $request->header('Referer'), '?#') ?: '',
            '/'.ltrim((string) $request->route()?->uri(), '/'),
            $request->userAgent(), $hints,
        ]);
    }

    /** Löscht Dateien nach Ablauf der Frist. */
    public function prune(): void
    {
        $oldest = now()->timezone(config('game.world.display_timezone'))->subDays(config('game.moderation.visitors.days'))->toDateString();
        foreach (glob(config('game.moderation.visitors.folder').'/*.csv') ?: [] as $file) {
            // Nur eigene Dateien, nichts anderes aus dem Ordner
            if (preg_match('~^besucher-(\d{4}-\d\d-\d\d)\.csv$~', basename($file), $match) === 1 && $match[1] < $oldest) {
                unlink($file);
            }
        }
    }

    /** @param  list<string|null>  $row */
    private function write(string $day, array $row): void
    {
        $folder = config('game.moderation.visitors.folder');
        if (! is_dir($folder)) {
            mkdir($folder, 0750, true);
        }
        $path = "{$folder}/besucher-{$day}.csv";
        $handle = fopen($path, 'ab');
        flock($handle, LOCK_EX);

        $size = fstat($handle)['size'];
        if ($size === 0) {
            chmod($path, 0640);
            // Kennzeichen für UTF-8, sonst zeigen Excel und LibreOffice Umlaute falsch
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, self::COLUMNS, ';', escape: '');
        }
        if ($size < config('game.moderation.visitors.max_megabytes') * 1_048_576) {
            fputcsv($handle, array_map($this->clean(...), $row), ';', escape: '');
        }
        fclose($handle);
    }

    /** Alles davon kann ein Angreifer frei wählen. */
    private function clean(?string $value): string
    {
        $value = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub((string) $value))), 0, 500);

        // Tabellenprogramme führen Zellen, die so beginnen, als Formel aus.
        return preg_match('/^[=+\-@]/', $value) === 1 ? "'{$value}" : $value;
    }
}
