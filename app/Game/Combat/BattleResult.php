<?php

namespace App\Game\Combat;

final readonly class BattleResult
{
    /**
     * @param  array<string, int>  $attackersLost
     * @param  array<int, array<string, int>>  $defendersLost  je Heimatdorf
     */
    public function __construct(
        public bool $won,
        public array $attackersLost,
        public array $defendersLost,
        public int $wallAfter,
    ) {}
}
