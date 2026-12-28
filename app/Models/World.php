<?php

namespace App\Models;

use App\Enums\WorldGoal;
use App\Exceptions\GameRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Eine Spielwelt mit eigener Karte, eigenen Dörfern, Stämmen und Ranglisten.
 *
 * Einstellungen einer laufenden Welt nur über App\Game\WorldSettings ändern:
 * Erträge werden aus der vergangenen Zeit berechnet und müssen vorher mit dem
 * alten Tempo abgerechnet werden.
 *
 * @property int $id
 * @property string $name
 * @property float $speed
 * @property float $troop_speed Lauftempo der Truppen, unabhängig von speed
 * @property float $loyalty_per_hour so viel Zustimmung kommt je Stunde zurück
 * @property float $protection_hours Anfängerschutz in echten Stunden, 0 = keiner
 * @property float $abandoned_speed Wachstum verlassener Dörfer, 0 = gar nicht
 * @property int $abandoned_per_player so viele Barbarendörfer kommen je Spieler dazu
 * @property bool $is_open ob neue Spieler beitreten können
 * @property int|null $max_players null = unbegrenzt
 * @property WorldGoal $goal
 * @property int|null $goal_percent Herrschaft: nötiger Anteil der Spielerdörfer
 * @property float|null $goal_hold_hours Herrschaft: so viele echte Stunden halten
 * @property CarbonImmutable|null $goal_starts_at ab dann zählt das Ziel
 * @property int|null $goal_min_villages Herrschaft: erst ab so vielen Spielerdörfern
 * @property string|null $goal_winner Zeitrunde: "player" oder "tribe"
 * @property CarbonImmutable|null $goal_ends_at Ende der Zeitrunde
 * @property int|null $leader_id Spieler oder Stamm, der gerade herrscht
 * @property CarbonImmutable|null $leader_since
 * @property float|null $leader_share
 * @property CarbonImmutable|null $finished_at danach ändert sich nichts mehr
 * @property Victory|null $victory
 */
class World extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $attributes = [
        'goal' => WorldGoal::None->value, 'goal_percent' => null, 'goal_hold_hours' => null, 'goal_starts_at' => null, 'goal_min_villages' => null, 'goal_winner' => null, 'goal_ends_at' => null,
        'leader_id' => null, 'leader_since' => null, 'leader_share' => null, 'finished_at' => null,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['goal' => WorldGoal::class, 'goal_percent' => 'integer', 'goal_hold_hours' => 'float', 'goal_starts_at' => 'immutable_datetime', 'goal_min_villages' => 'integer', 'goal_ends_at' => 'immutable_datetime',
            'leader_id' => 'integer', 'leader_since' => 'immutable_datetime', 'leader_share' => 'float', 'finished_at' => 'immutable_datetime',
            'speed' => 'float', 'troop_speed' => 'float', 'loyalty_per_hour' => 'float', 'protection_hours' => 'float', 'abandoned_speed' => 'float', 'abandoned_per_player' => 'integer', 'max_players' => 'integer', 'is_open' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Ohne eigene Angabe richten sich Truppen und Zustimmung nach dem Tempo der Welt.
        static::creating(function (World $world): void {
            $given = $world->getAttributes();
            $world->abandoned_per_player = $given['abandoned_per_player'] ?? config('game.world.abandoned.per_player');
            $world->protection_hours = $given['protection_hours'] ?? round(config('game.world.protection_hours') / $world->speed, 2);
            $world->max_players = $given['max_players'] ?? null;
            $world->troop_speed = $given['troop_speed'] ?? $world->speed;
            $world->loyalty_per_hour = $given['loyalty_per_hour'] ?? $world->speed * config('game.combat.loyalty.regeneration_per_hour');
        });
    }

    /** @return HasMany<WorldPlayer, $this> */
    public function players(): HasMany
    {
        return $this->hasMany(WorldPlayer::class);
    }

    /** @return HasOne<Victory, $this> */
    public function victory(): HasOne
    {
        return $this->hasOne(Victory::class);
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    public function mustRun(): void
    {
        if ($this->isFinished()) {
            throw new GameRuleException('Diese Welt ist entschieden. Hier lässt sich nichts mehr ändern.');
        }
    }

    /** Gewinnt ein Stamm und kein einzelner Spieler? */
    public function tribeWins(): bool
    {
        return $this->goal === WorldGoal::Tribe || ($this->goal === WorldGoal::Round && $this->goal_winner === 'tribe');
    }

    /** Dann gewinnt, wer gerade herrscht; null, wenn das niemand tut. */
    public function victoryAt(): ?CarbonImmutable
    {
        return $this->leader_since?->addSeconds((int) round($this->goal_hold_hours * 3600));
    }

    public function leaderName(): string
    {
        return ($this->tribeWins() ? Tribe::whereKey($this->leader_id)->value('name') : User::whereKey($this->leader_id)->value('name')) ?? 'Jemand';
    }

    /** So lange muss jemand im Stamm sein, um mitzugewinnen. */
    public function latecomerSeconds(): int
    {
        $length = $this->goal === WorldGoal::Round ? $this->goal_starts_at->diffInSeconds($this->goal_ends_at) : $this->goal_hold_hours * 3600;

        return (int) min(config('game.victory.latecomer_hours') * 3600, $length / 2);
    }

    public function isFull(int $players): bool
    {
        return $this->max_players !== null && $players >= $this->max_players;
    }

    /** Sekunden zwischen zwei Ausbauten eines verlassenen Dorfs; null, wenn sie nicht wachsen. */
    public function growthSeconds(): ?int
    {
        return $this->abandoned_speed <= 0 ? null
            : max(1, (int) round(config('game.world.abandoned.growth.hours') * 3600 / $this->speed / $this->abandoned_speed));
    }
}
