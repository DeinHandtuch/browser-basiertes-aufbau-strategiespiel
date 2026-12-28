<?php

namespace App\Support;

/**
 * Liest Browser, System und Gerät aus der Browserkennung. Die schickt der
 * Browser selbst, sie lässt sich also fälschen und ist nur ein Hinweis.
 */
final readonly class BrowserInfo
{
    /** Reihenfolge zählt: Viele Browser geben sich zusätzlich als Chrome oder Safari aus. */
    private const array BROWSERS = [
        'Edge' => '~\bEdg(?:e|A|iOS)?/(\d+)~',
        'Opera' => '~\b(?:OPR|OPiOS|Opera)/(\d+)~',
        'Samsung Internet' => '~\bSamsungBrowser/(\d+)~',
        'Vivaldi' => '~\bVivaldi/(\d+)~',
        'Firefox' => '~\b(?:Firefox|FxiOS)/(\d+)~',
        'Chrome' => '~\b(?:Chrome|CriOS|Chromium)/(\d+)~',
        'Safari' => '~\bVersion/(\d+)[\d.]* .*Safari/~',
    ];

    private const array SYSTEMS = [
        'Windows' => '~Windows~',
        'iOS' => '~iPhone|iPad|iPod~',
        'Android' => '~Android~',
        'ChromeOS' => '~CrOS~',
        'macOS' => '~Mac OS X|Macintosh~',
        'Linux' => '~Linux|X11~',
    ];

    public function __construct(public string $browser, public string $system, public string $device) {}

    public static function from(?string $agent): self
    {
        $agent = (string) $agent;
        $device = match (true) {
            $agent === '' => 'Unbekannt',
            preg_match('~bot\b|crawl|spider|slurp|curl|wget|python|headless|http-?client|preview|monitor~i', $agent) === 1 => 'Programm',
            preg_match('~iPad|Tablet|Android(?!.*Mobile)~', $agent) === 1 => 'Tablet',
            preg_match('~Mobile|iPhone|iPod~', $agent) === 1 => 'Handy',
            default => 'Computer',
        };

        $browser = 'Unbekannt';
        foreach (self::BROWSERS as $name => $pattern) {
            if (preg_match($pattern, $agent, $match) === 1) {
                $browser = "{$name} {$match[1]}";
                break;
            }
        }
        $system = 'Unbekannt';
        foreach (self::SYSTEMS as $name => $pattern) {
            if (preg_match($pattern, $agent) === 1) {
                $system = $name;
                break;
            }
        }

        return new self($browser, $system, $device);
    }

    public function label(): string
    {
        return "{$this->browser} · {$this->system} · {$this->device}";
    }
}
