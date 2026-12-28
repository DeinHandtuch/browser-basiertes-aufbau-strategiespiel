<?php

namespace App\Support;

/**
 * Prüft ein hochgeladenes PNG oder JPEG und baut es ohne Beiwerk neu zusammen.
 *
 * Fotos enthalten oft den Aufnahmeort, und an Bilder lassen sich fremde Daten
 * anhängen. Übrig bleiben nur die Teile, die man zum Anzeigen braucht.
 */
final class ImageCleaner
{
    private const string PNG = "\x89PNG\r\n\x1a\n";

    /** @return array{mime: string, data: string}|null null, wenn es kein gültiges Bild ist */
    public static function clean(string $bytes, int $minSide, int $maxSide): ?array
    {
        $data = str_starts_with($bytes, self::PNG) ? self::png($bytes)
            : (str_starts_with($bytes, "\xFF\xD8\xFF") ? self::jpeg($bytes) : null);
        $info = $data === null ? false : @getimagesizefromstring($data);

        if ($info === false || min($info[0], $info[1]) < $minSide || max($info[0], $info[1]) > $maxSide) {
            return null;
        }

        return ['mime' => $info[2] === IMAGETYPE_PNG ? 'image/png' : 'image/jpeg', 'data' => $data];
    }

    /** Ein PNG besteht aus Blöcken: Länge, Name, Inhalt, Prüfsumme. */
    private static function png(string $bytes): ?string
    {
        $clean = self::PNG;
        $pixels = false;

        for ($at = 8; $at + 12 <= strlen($bytes);) {
            $length = unpack('N', $bytes, $at)[1];
            $type = substr($bytes, $at + 4, 4);
            if ($at + 12 + $length > strlen($bytes)
                || unpack('N', $bytes, $at + 8 + $length)[1] !== crc32(substr($bytes, $at + 4, 4 + $length))
                || ($at === 8) !== ($type === 'IHDR')) {
                return null;
            }
            if (in_array($type, ['IHDR', 'PLTE', 'tRNS', 'IDAT', 'IEND'], true)) {
                $clean .= substr($bytes, $at, 12 + $length);
            }
            $pixels = $pixels || $type === 'IDAT';
            if ($type === 'IEND') {
                return $pixels ? $clean : null;
            }
            $at += 12 + $length;
        }

        return null;
    }

    /** Ein JPEG besteht aus Abschnitten: Kennung, Länge, Inhalt. Nach SOS folgen die Bilddaten. */
    private static function jpeg(string $bytes): ?string
    {
        $clean = "\xFF\xD8";
        $size = strlen($bytes);
        $pixels = false;

        for ($at = 2; $at + 2 <= $size;) {
            if ($bytes[$at] !== "\xFF") {
                return null;
            }
            $marker = ord($bytes[$at + 1]);
            if ($marker === 0xFF) { // Füllbyte
                $at++;

                continue;
            }
            if ($marker === 0xD9) { // Ende: Alles dahinter fällt weg.
                return $pixels ? $clean."\xFF\xD9" : null;
            }
            if ($marker < 0xC0 || ($marker >= 0xD0 && $marker <= 0xD8) || $at + 4 > $size) {
                return null;
            }
            $end = $at + 2 + unpack('n', $bytes, $at + 2)[1];
            if ($end < $at + 4 || $end > $size) {
                return null;
            }
            if ($marker === 0xDA) {
                $pixels = true;
                // Bis zur nächsten echten Kennung: FF 00 und FF D0 bis D7 gehören zu den Bilddaten.
                while (($end = strpos($bytes, "\xFF", $end)) !== false && $end + 1 < $size
                    && ($bytes[$end + 1] === "\x00" || (ord($bytes[$end + 1]) & 0xF8) === 0xD0)) {
                    $end += 2;
                }
                if ($end === false) {
                    return null;
                }
            }
            // APP0 bis APP15 und Kommentare weglassen. APP14 sagt, wie die Farben gemeint sind.
            if (($marker < 0xE0 || $marker > 0xEF || $marker === 0xEE) && $marker !== 0xFE) {
                $clean .= substr($bytes, $at, $end - $at);
            }
            $at = $end;
        }

        return null;
    }
}
