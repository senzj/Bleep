<?php

namespace App\Services\Mentions;

use App\Models\Comments;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Parses `@username` tokens and keeps the mention pivots in sync.
 *
 * Bodies stay plain text everywhere; this service only records who was named so
 * rendering and notifications can agree on the same set.
 */
class MentionService
{
    /**
     * @return array<int, string>
     */
    public static function usernames(?string $body): array
    {
        if ($body === null || trim($body) === '') {
            return [];
        }

        preg_match_all('/(?<![A-Za-z0-9_.-])@([A-Za-z0-9_.-]{1,32})/', $body, $matches);

        return collect($matches[1] ?? [])
            ->map(fn (string $name) => rtrim($name, '.'))
            ->filter(fn (string $name) => $name !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $usernames
     * @param  Collection<int, User>|null  $candidates
     * @return Collection<int, User>
     */
    public static function resolve(array $usernames, ?Collection $candidates = null, ?int $excludeUserId = null): Collection
    {
        if ($usernames === []) {
            return collect();
        }

        if ($candidates === null) {
            $candidates = User::query()->whereIn('username', $usernames)->get();
        }

        $wanted = collect($usernames)->mapWithKeys(fn (string $name) => [strtolower($name) => true]);

        return $candidates
            ->filter(fn (User $user) => $wanted->has(strtolower((string) $user->username)))
            ->reject(fn (User $user) => $excludeUserId !== null && (int) $user->id === $excludeUserId)
            ->unique('id')
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    public static function syncMessage(Message $message): Collection
    {
        $conversation = $message->conversation()->with('participants')->first();
        $participants = $conversation
            ? $conversation->participants->whereIn(
                'id',
                $conversation->activeParticipantIds($conversation->participants),
            )
            : collect();

        $users = self::resolve(
            self::usernames($message->body),
            $participants,
            (int) $message->sender_id,
        );

        $message->mentions()->sync($users->pluck('id')->all());

        return $users;
    }

    /**
     * @return Collection<int, User>
     */
    public static function syncComment(Comments $comment): Collection
    {
        $users = self::resolve(
            self::usernames($comment->message),
            null,
            (int) $comment->user_id,
        );

        $comment->mentions()->sync($users->pluck('id')->all());

        return $users;
    }
}
