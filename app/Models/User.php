<?php

namespace App\Models;

use App\Enums\Hotkey;
use App\Enums\UserRole;
use App\Game\Worlds;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property UserRole $role
 * @property CarbonImmutable|null $last_active_at
 * @property CarbonImmutable|null $banned_until
 * @property string|null $ban_reason
 * @property array{hotkeys?: array<string, string>, day_night?: bool, hide_protection?: bool}|null $settings
 * @property int $seen_announcement_id bis hierhin sind Rundmeldungen weggeklickt
 */
// Nur diese Felder dürfen aus Formularen stammen. Rolle, Schutz und Sperre
// werden ausschließlich vom Server gesetzt.
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => UserRole::Player->value,
        'last_active_at' => null,
        'banned_until' => null,
        'ban_reason' => null,
        'seen_announcement_id' => 0,
        'settings' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'last_active_at' => 'immutable_datetime',
            'banned_until' => 'immutable_datetime',
            'settings' => 'array',
        ];
    }

    /**
     * Dörfer in der aktuellen Welt.
     *
     * @return HasMany<Village, $this>
     */
    public function villages(): HasMany
    {
        return $this->allVillages()->where('villages.world_id', app(Worlds::class)->id());
    }

    /** @return HasMany<Village, $this> */
    public function allVillages(): HasMany
    {
        return $this->hasMany(Village::class);
    }

    /** Ende des Anfängerschutzes in der aktuellen Welt. */
    public function protectedUntil(): ?CarbonImmutable
    {
        return WorldPlayer::where('user_id', $this->id)->where('world_id', app(Worlds::class)->id())->first()?->protected_until;
    }

    public function isProtected(): bool
    {
        return $this->isProtectedAt(now());
    }

    public function isProtectedAt(CarbonInterface $time): bool
    {
        return $this->protectedUntil()?->greaterThan($time) ?? false;
    }

    public function unreadReports(): int
    {
        return ReportRecipient::where('user_id', $this->id)->whereNull('deleted_at')->whereNull('read_at')
            ->whereRelation('report', 'world_id', app(Worlds::class)->id())->count();
    }

    /**
     * Stamm in der aktuellen Welt.
     *
     * @return HasOne<TribeMember, $this>
     */
    public function membership(): HasOne
    {
        return $this->hasOne(TribeMember::class)->where('tribe_members.world_id', app(Worlds::class)->id());
    }

    /** Älteste noch nicht weggeklickte Rundmeldung seit der Registrierung. */
    public function nextAnnouncement(): ?Announcement
    {
        return Announcement::where('id', '>', $this->seen_announcement_id)->where('created_at', '>=', $this->created_at)->oldest('id')->first();
    }

    public function unreadMessages(): int
    {
        return ConversationParticipant::where('user_id', $this->id)
            ->join('conversations', 'conversations.id', '=', 'conversation_participants.conversation_id')
            ->whereColumn('conversations.last_message_id', '>', 'read_message_id')
            ->whereColumn('conversations.last_message_id', '>', 'cleared_message_id')->count();
    }

    /** Neues im Stamm: Einladungen und Themen mit ungelesenen Beiträgen. */
    public function tribeNews(): int
    {
        $world = app(Worlds::class)->id();

        return TribeInvitation::where('user_id', $this->id)->whereRelation('tribe', 'world_id', $world)->count()
            + ForumThread::join('tribe_members', 'tribe_members.tribe_id', '=', 'forum_threads.tribe_id')
                ->where('tribe_members.user_id', $this->id)->where('tribe_members.world_id', $world)
                ->leftJoin('forum_reads', fn (JoinClause $join) => $join->on('forum_reads.forum_thread_id', '=', 'forum_threads.id')->where('forum_reads.user_id', $this->id))
                ->whereRaw('forum_threads.last_post_id > coalesce(forum_reads.read_post_id, 0)')->count();
    }

    /** @return BelongsToMany<User, $this> */
    public function blocked(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'user_blocks', 'user_id', 'blocked_id');
    }

    /** @return BelongsToMany<Victory, $this> */
    public function victories(): BelongsToMany
    {
        return $this->belongsToMany(Victory::class, 'victory_user');
    }

    public function hasBlocked(self $other): bool
    {
        return $this->blocked()->whereKey($other->id)->exists();
    }

    /** @return array<string, string> Aktion => Taste, leer wenn abgeschaltet */
    public function hotkeys(): array
    {
        $own = $this->settings['hotkeys'] ?? [];
        $keys = [];
        foreach (Hotkey::cases() as $hotkey) {
            // Eine später dazugekommene Taste nimmt keiner selbst gewählten den Platz weg.
            $keys[$hotkey->value] = $own[$hotkey->value] ?? (in_array($hotkey->default(), $own, true) ? '' : $hotkey->default());
        }

        return $keys;
    }

    /** Ob das Dorf nachts dunkel wird. */
    public function wantsDayAndNight(): bool
    {
        return $this->settings['day_night'] ?? true;
    }

    /** Ob der Hinweis auf den eigenen Anfängerschutz ausgeschaltet ist. */
    public function hidesProtection(): bool
    {
        return $this->settings['hide_protection'] ?? false;
    }

    public function isBanned(): bool
    {
        return $this->banned_until?->isFuture() ?? false;
    }
}
