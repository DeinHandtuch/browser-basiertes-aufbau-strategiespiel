<?php

namespace App\Support;

use App\Enums\Hotkey;

/** Übersetzt die Tasten eines Spielers in die Adressen, zu denen sie führen. */
final class HotkeyTargets
{
    /**
     * @param  array<string, string>  $keys  siehe User::hotkeys()
     * @param  list<int>  $villages  eigene Dörfer in der Reihenfolge der Pfeile
     * @return object leer als {} statt []
     */
    public static function for(array $keys, array $villages, ?int $current): object
    {
        $count = count($villages);
        $at = (int) array_search($current, $villages, true);

        $targets = [];
        foreach (Hotkey::cases() as $hotkey) {
            $target = match ($hotkey) {
                Hotkey::Previous => $count > 1 ? ['url' => route('village.show', $villages[($at + $count - 1) % $count]), 'rel' => 'prev'] : null,
                Hotkey::Next => $count > 1 ? ['url' => route('village.show', $villages[($at + 1) % $count]), 'rel' => 'next'] : null,
                Hotkey::Map => ['url' => route('map')],
                Hotkey::Village => ['url' => route('game')],
                Hotkey::Ranking => ['url' => route('ranking')],
                Hotkey::Troops => ['url' => route('troops')],
                Hotkey::Simulator => ['url' => route('simulator')],
            };
            if ($target !== null && $keys[$hotkey->value] !== '') {
                $targets[$keys[$hotkey->value]] = $target;
            }
        }

        return (object) $targets;
    }
}
