<?php

namespace App\Services\Chat;

use App\Models\Message;
use App\Models\User;
use App\Services\ContentWindowService;
use Illuminate\Support\Str;

class ChatMessageFormatter
{
    /**
     * Relations required to format a message without triggering N+1 queries.
     *
     * @return array<int|string, mixed>
     */
    public static function relations(): array
    {
        return [
            'sender:id,username,dname,profile_picture',
            'conversation.participants:id,username,dname',
            'deliveries.user:id,username,dname,profile_picture',
            'mediaItems:id,message_id,media_path,media_type,media_kind,media_duration,media_metadata,content_hash',
            'reactions.user:id,username,dname,profile_picture',
            'mentions:id,username,dname,profile_picture',
            'pinnedBy:id,username,dname,profile_picture',
            'sharedBleep' => function ($query) {
                $query->withTrashed()->with([
                    'user:id,username,dname,profile_picture',
                    'user.preferences',
                    'media',
                ]);
            },
            'replyTo' => function ($query) {
                $query->withTrashed()->with([
                    'sender:id,username,dname,profile_picture',
                    'mediaItems:id,message_id,media_path,media_type,media_kind,media_duration,media_metadata,content_hash',
                    'sharedBleep' => function ($bleep) {
                        $bleep->withTrashed()->with([
                            'user:id,username,dname,profile_picture',
                            'user.preferences',
                            'media',
                        ]);
                    },
                ]);
            },
        ];
    }

    public static function format(Message $message, ?int $viewerId = null): array
    {
        $message->loadMissing(self::relations());

        $isDeleted = $message->trashed();

        $mediaItems = $message->mediaItems
            ->map(fn ($item) => [
                'id' => $item->id,
                'media_path' => $item->media_path,
                'media_url' => asset('storage/'.ltrim($item->media_path, '/')),
                'media_type' => $item->media_type,
                'media_kind' => $item->media_kind,
                'media_duration' => $item->media_duration,
                'media_metadata' => $item->media_metadata,
                'content_hash' => $item->content_hash,
            ])
            ->values();

        $primaryMedia = $mediaItems->first();

        $reactions = $message->reactions
            ->map(fn ($r) => [
                'id' => $r->id,
                'user_id' => $r->user_id,
                'emoji' => $r->emoji,
                'user' => [
                    'id' => $r->user?->id,
                    'username' => $r->user?->username,
                    'dname' => $r->user?->dname,
                    'profile_picture_url' => $r->user?->profile_picture_url,
                ],
            ])
            ->values();

        $replyTo = null;
        if ($message->replyTo) {
            $replyToMsg = $message->replyTo;
            $replyToDeleted = $replyToMsg->trashed();

            $replyMediaItems = $replyToMsg->mediaItems
                ->map(fn ($item) => [
                    'id' => $item->id,
                    'media_path' => $item->media_path,
                    'media_url' => asset('storage/'.ltrim($item->media_path, '/')),
                    'media_type' => $item->media_type,
                    'media_kind' => $item->media_kind,
                    'media_duration' => $item->media_duration,
                    'media_metadata' => $item->media_metadata,
                    'content_hash' => $item->content_hash,
                ])
                ->values();

            $replyPrimaryMedia = $replyMediaItems->first();

            $replyTo = [
                'id' => $replyToMsg->id,
                'sender_id' => $replyToMsg->sender_id,
                'sender' => [
                    'id' => $replyToMsg->sender?->id,
                    'username' => $replyToMsg->sender?->username,
                    'dname' => $replyToMsg->sender?->dname,
                    'profile_picture_url' => $replyToMsg->sender?->profile_picture_url,
                ],
                'body' => $replyToDeleted ? null : $replyToMsg->body,
                'is_deleted' => $replyToDeleted,
                'shared_bleep' => self::formatSharedBleep($replyToMsg, $viewerId, $replyToDeleted),
                // Keep these single-media fields for backward compatibility in older clients.
                'media_path' => ($replyToDeleted || ! $replyPrimaryMedia) ? null : ($replyPrimaryMedia['media_path'] ?? null),
                'media_url' => ($replyToDeleted || ! $replyPrimaryMedia) ? null : ($replyPrimaryMedia['media_url'] ?? null),
                'media_type' => $replyPrimaryMedia['media_type'] ?? null,
                'media_kind' => $replyPrimaryMedia['media_kind'] ?? 'none',
                'media_duration' => $replyPrimaryMedia['media_duration'] ?? null,
                'media_items' => $replyToDeleted ? [] : $replyMediaItems,
            ];
        }

        // Former members and stray pivots must never count towards delivery or
        // read state, otherwise a one-to-one thread can wait on someone who is
        // no longer part of it.
        $activeParticipantIds = $message->conversation->activeParticipantIds(
            $message->conversation->participants,
        );

        $participantCount = count($activeParticipantIds);
        $deliveryCount = $message->deliveries
            ->where('user_id', '!=', $message->sender_id)
            ->whereIn('user_id', $activeParticipantIds)
            ->whereNotNull('delivered_at')
            ->count();

        $readDeliveries = $message->deliveries
            ->where('user_id', '!=', $message->sender_id)
            ->whereIn('user_id', $activeParticipantIds)
            ->whereNotNull('read_at');

        $readCount = $readDeliveries->count();
        $requiredCount = max($participantCount - 1, 0);

        $status = 'sent';
        if ($viewerId !== null && $viewerId !== (int) $message->sender_id) {
            $status = 'received';
        } elseif ($requiredCount === 0) {
            $status = 'sent';
        } elseif ($readCount >= $requiredCount) {
            $status = 'seen';
        } elseif ($deliveryCount >= $requiredCount) {
            $status = 'delivered';
        }

        $seenBy = $readDeliveries
            ->map(fn ($delivery) => [
                'id' => $delivery->user_id,
                'username' => $delivery->user?->username,
                'dname' => $delivery->user?->dname,
                'read_at' => optional($delivery->read_at)?->toIso8601String(),
                'profile_picture_url' => $delivery->user?->profile_picture_url,
            ])
            ->values();

        // Mirrors seen_by so the receipt UI can group delivered participants the
        // same way it groups readers.
        $deliveredTo = $message->deliveries
            ->where('user_id', '!=', $message->sender_id)
            ->whereIn('user_id', $activeParticipantIds)
            ->whereNotNull('delivered_at')
            ->map(fn ($delivery) => [
                'id' => $delivery->user_id,
                'username' => $delivery->user?->username,
                'dname' => $delivery->user?->dname,
                'delivered_at' => optional($delivery->delivered_at)?->toIso8601String(),
                'profile_picture_url' => $delivery->user?->profile_picture_url,
            ])
            ->values();

        // Voice notes are "heard" the moment the recipient starts playing one.
        // The sender always sees them as heard so their own note has no dot.
        $voiceHeard = $viewerId !== null && (
            (int) $message->sender_id === (int) $viewerId
            || $message->deliveries->firstWhere('user_id', $viewerId)?->voice_heard_at !== null
        );

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'sender_id' => $message->sender_id,
            'type' => $message->type ?: 'user',
            'system_event' => $message->system_event,
            'system_meta' => $message->system_meta,
            'sender' => [
                'id' => $message->sender?->id,
                'username' => $message->sender?->username,
                'dname' => $message->sender?->dname,
                'profile_picture_url' => $message->sender?->profile_picture_url,
            ],
            'body' => $isDeleted ? null : $message->body,
            // Keep these single-media fields for backward compatibility in older clients.
            'media_path' => ($isDeleted || ! $primaryMedia) ? null : ($primaryMedia['media_path'] ?? null),
            'media_url' => ($isDeleted || ! $primaryMedia) ? null : ($primaryMedia['media_url'] ?? null),
            'media_type' => $primaryMedia['media_type'] ?? null,
            'media_kind' => $primaryMedia['media_kind'] ?? 'none',
            'media_duration' => $primaryMedia['media_duration'] ?? null,
            'media_items' => $isDeleted ? [] : $mediaItems,
            'client_uuid' => $message->client_uuid,
            'is_edited' => (bool) $message->is_edited,
            'edited_at' => optional($message->edited_at)?->toIso8601String(),
            'is_pinned' => $message->pinned_at !== null,
            'pinned_at' => optional($message->pinned_at)?->toIso8601String(),
            'pinned_by' => $message->pinnedBy ? [
                'id' => $message->pinnedBy->id,
                'username' => $message->pinnedBy->username,
                'dname' => $message->pinnedBy->dname,
                'profile_picture_url' => $message->pinnedBy->profile_picture_url,
            ] : null,
            'forwarded_from_message_id' => $message->forwarded_from_message_id,
            'is_forwarded' => $message->forwarded_from_message_id !== null,
            'is_deleted' => $isDeleted,
            'deleted_at' => optional($message->deleted_at)?->toIso8601String(),
            'can_edit' => ! $isDeleted
                && $viewerId !== null
                && (int) $message->sender_id === (int) $viewerId
                && ContentWindowService::canEdit($message->created_at),
            'can_delete' => ! $isDeleted
                && $viewerId !== null
                && (int) $message->sender_id === (int) $viewerId
                && ContentWindowService::canDelete($message->created_at),
            'status' => $status,
            'voice_heard' => (bool) $voiceHeard,
            'delivery_count' => $deliveryCount,
            'read_count' => $readCount,
            'seen_by' => $seenBy,
            'delivered_to' => $deliveredTo,
            'created_at' => optional($message->created_at)?->toIso8601String(),
            'updated_at' => optional($message->updated_at)?->toIso8601String(),
            'reply_to_id' => $message->reply_to_id,
            'reply_to' => $replyTo,
            'shared_bleep' => self::formatSharedBleep($message, $viewerId, $isDeleted),
            'reactions' => $reactions,
            'mentions' => $isDeleted ? [] : $message->mentions->map(fn (User $mentioned) => [
                'id' => $mentioned->id,
                'username' => $mentioned->username,
                'dname' => $mentioned->dname,
            ])->values(),
        ];
    }

    /**
     * Render snapshot of a bleep sent through "Send in chat".
     *
     * Returns `null` when the message carries no bleep, and a bare
     * `available: false` card when the bleep is gone or hidden from this
     * viewer, so the bubble never links to something that 404s.
     *
     * @return array<string, mixed>|null
     */
    private static function formatSharedBleep(Message $message, ?int $viewerId, bool $isDeleted): ?array
    {
        if (! $message->shared_bleep_id) {
            return null;
        }

        $unavailable = ['id' => (int) $message->shared_bleep_id, 'available' => false];

        if ($isDeleted) {
            return $unavailable;
        }

        $bleep = $message->sharedBleep;

        // Participants are already eager loaded by relations(), so visibility
        // checks use the real viewer model without another query.
        $viewer = $viewerId !== null
            ? $message->conversation->participants->firstWhere('id', $viewerId)
            : null;

        if (! $bleep || ! $bleep->isVisibleTo($viewer)) {
            return $unavailable;
        }

        $isAnonymous = (bool) $bleep->is_anonymous;

        // NSFW posts never render a media preview inside chat. Any media type
        // is fair game for safe bleeps so shared video and audio posts show a
        // preview instead of falling back to a text-only card.
        $media = $bleep->is_nsfw ? null : $bleep->media->first();

        return [
            'id' => $bleep->id,
            'available' => true,
            'url' => route('post', $bleep->id),
            'excerpt' => self::excerpt($bleep->message),
            'is_anonymous' => $isAnonymous,
            'is_nsfw' => (bool) $bleep->is_nsfw,
            'author_name' => $isAnonymous ? 'Anonymous' : ($bleep->user?->dname ?? 'Unknown'),
            'author_username' => $isAnonymous ? null : $bleep->user?->username,
            'author_profile_picture_url' => $isAnonymous ? null : $bleep->user?->profile_picture_url,
            'media_url' => match (true) {
                $media === null => null,
                $media->type === 'image' => $media->url(),
                default => route('media.stream', ['path' => $media->path]),
            },
            'media_type' => $media?->type,
            'media_mime' => $media?->mime_type,
            'media_duration' => $media?->duration_seconds,
            'created_at' => optional($bleep->created_at)->toIso8601String(),
            'views' => (int) ($bleep->views ?? 0),
        ];
    }

    private static function excerpt(?string $text, int $limit = 140): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        if ($text === '') {
            return null;
        }

        return Str::limit($text, $limit);
    }
}
