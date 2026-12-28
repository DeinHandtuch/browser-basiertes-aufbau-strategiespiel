{{--
    Ein Haus schräg von vorn, als Teil einer SVG-Zeichnung.
    x, y = vordere Ecke am Boden, a und b = Länge der linken und rechten Wand,
    h = Wandhöhe, r = Dachhöhe (0 = flach), door und windows = Lage auf der rechten Wand (0 bis 1)
--}}
@props(['x' => 0, 'y' => 0, 'a' => 30, 'b' => 40, 'h' => 22, 'r' => 18, 'look' => 'timber', 'door' => null, 'windows' => []])
@php
    [$left, $right, $front, $back] = [
        'timber' => ['#b98d5c', '#9c7145', '#8a4a2c', '#a55f3b'],
        'plaster' => ['#efe3c8', '#d6c6a2', '#a34722', '#bd6239'],
        'stone' => ['#cfcabb', '#aba693', '#56696f', '#6d8289'],
        'straw' => ['#d8b27c', '#b98f5a', '#c9a04a', '#dcb963'],
        'noble' => ['#f1ead8', '#d8cdb2', '#3c5f7d', '#4f789b'],
        'earth' => ['#8d7355', '#735b41', '#6d8a4c', '#7f9f5a'],
    ][$look];
    $points = fn (array ...$list): string => implode(' ', array_map(fn (array $p): string => round($p[0], 1).','.round($p[1], 1), $list));
    // Ein Rechteck auf der rechten Wand
    $panel = fn (float $t, float $w, float $from, float $to): string => $points(
        [$x + $t * $b, $y - $t * $b / 2 - $from], [$x + $t * $b + $w, $y - ($t * $b + $w) / 2 - $from],
        [$x + $t * $b + $w, $y - ($t * $b + $w) / 2 - $to], [$x + $t * $b, $y - $t * $b / 2 - $to],
    );
    $apex = [$x - $a / 2, $y - $a / 4 - $h - $r];
    $end = [$apex[0] + $b, $apex[1] - $b / 2];
    $leftTop = [$x - $a, $y - $a / 2 - $h];
    $frontTop = [$x, $y - $h];
    $rightTop = [$x + $b, $y - $b / 2 - $h];
@endphp
<polygon points="{{ $points($leftTop, $apex, $end, [$x - $a + $b, $y - ($a + $b) / 2 - $h]) }}" fill="{{ $back }}"/>
<polygon points="{{ $points([$x - $a, $y - $a / 2], [$x, $y], $frontTop, $apex, $leftTop) }}" fill="{{ $left }}"/>
<polygon points="{{ $points([$x, $y], [$x + $b, $y - $b / 2], $rightTop, $frontTop) }}" fill="{{ $right }}"/>
<polygon points="{{ $points($frontTop, $rightTop, $end, $apex) }}" fill="{{ $front }}"/>
@if ($door !== null)
    <polygon points="{{ $panel($door, 9, 0, min(16, $h - 3)) }}" fill="#4a3322"/>
@endif
@foreach ($windows as $window)
    <polygon points="{{ $panel($window, 6, $h * .4, $h * .72) }}" fill="#f6d77a" class="window"/>
@endforeach
