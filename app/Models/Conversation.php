<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Conversation extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'is_group',
        'invite_only',
        'invite_token',
        'creator_id',
        'chat_theme',
        'chat_bg',
        'shared_theme',
        'shared_theme_set_by',
        'shared_theme_set_at',
        'avatar_path',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'is_group' => 'boolean',
            'invite_only' => 'boolean',
            'shared_theme' => 'array',
            'shared_theme_set_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function sharedThemeSetter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_theme_set_by');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_user')
            ->withPivot([
                'role',
                'theme_opt_out',
                'last_read_at',
                'left_at',
                'joined_at',
                'is_muted',
                'muted_until',
                'is_pinned',
                'is_archived',
                'snoozed_until',
            ])
            ->withTimestamps();
    }

    /**
     * Members who are still in the conversation. People who left a group keep
     * their pivot row for history but lose access to the transcript.
     */
    public function activeParticipants(): BelongsToMany
    {
        return $this->participants()->wherePivotNull('left_at');
    }

    /**
     * Strict membership check used by every chat endpoint and broadcast
     * channel. A direct conversation is limited to its first two members so a
     * stray pivot row can never turn a one-to-one thread into a group.
     */
    public function hasAccessFor(User|int $user): bool
    {
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        $isActiveMember = $this->activeParticipants()
            ->where('users.id', $userId)
            ->exists();

        if (! $isActiveMember) {
            return false;
        }

        if ($this->is_group) {
            return true;
        }

        return in_array($userId, $this->directParticipantIds(), true);
    }

    /**
     * Left group members keep read-only access to the history they were part
     * of, but they can no longer send, react or receive live updates.
     */
    public function canReadHistoryFor(User|int $user): bool
    {
        if ($this->hasAccessFor($user)) {
            return true;
        }

        if (! $this->is_group) {
            return false;
        }

        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return $this->participants()
            ->where('users.id', $userId)
            ->exists();
    }

    /**
     * The two people a direct conversation belongs to. The creator keeps their
     * place, and the earliest joiner fills the other slot.
     *
     * @return array<int, int>
     */
    public function directParticipantIds(): array
    {
        // Use the same creator-first rule as the receipt formatter. Sorting by
        // join time alone could drop the creator when an old stray pivot row
        // joined earlier.
        return $this->activeParticipantIds($this->activeParticipants()->get());
    }

    /**
     * Active member ids for a loaded participant collection, used by the
     * message formatter to keep receipts free of former members.
     *
     * @param  Collection<int, User>|null  $participants
     * @return array<int, int>
     */
    public function activeParticipantIds(?Collection $participants = null): array
    {
        $members = ($participants ?? $this->participants)
            ->filter(fn (User $participant) => $participant->pivot?->left_at === null);

        if (! $this->is_group && $members->count() > 2) {
            $creatorId = (int) $this->creator_id;
            $creator = $members->firstWhere('id', $creatorId);
            $other = $members
                ->reject(fn (User $participant) => (int) $participant->id === $creatorId)
                ->sortBy(fn (User $participant) => sprintf(
                    '%s|%010d',
                    (string) ($participant->pivot?->joined_at ?? ''),
                    (int) $participant->id,
                ))
                ->first();

            $members = collect(array_filter([$creator, $other]));
        }

        return $members
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * The most recent message in the conversation, including soft-deleted messages.
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->withTrashed()->latestOfMany();
    }

    /**
     * Join requests raised by an invite link or a direct add on an
     * invite-only group. Pending rows are invisible to the requested member.
     */
    public function invites(): HasMany
    {
        return $this->hasMany(ConversationInvite::class);
    }
}
