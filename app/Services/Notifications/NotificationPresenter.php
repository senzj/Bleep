<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Models\Notification;
use Illuminate\Support\Str;

/**
 * Turns a notification row into the payload consumed by the bell, the inbox
 * page and the broadcast event. All copy lives here so the three surfaces
 * never drift apart.
 */
class NotificationPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Notification $notification): array
    {
        $notification->loadMissing('actor:id,username,dname,profile_picture');

        $data = $notification->data ?? [];
        $anonymous = (bool) ($data['anonymous'] ?? false);

        $actorName = $anonymous
            ? 'Someone'
            : ($data['actor_name'] ?? $notification->actor?->dname ?? 'Someone');

        $actor = (! $anonymous && $notification->actor)
            ? [
                'id' => $notification->actor->id,
                'username' => $notification->actor->username,
                'dname' => $notification->actor->dname,
                'profile_picture_url' => $notification->actor->profile_picture_url,
                'url' => route('user.profile', $notification->actor->username),
            ]
            : null;

        $url = self::relativeUrl($notification->url);
        $navigable = $url !== null
            && $url !== self::relativeUrl(route('notifications.index'));

        return [
            'id' => $notification->id,
            'type' => $notification->type->value,
            'type_label' => Str::headline($notification->type->value),
            'audience' => $notification->audience->value,
            'audience_label' => $notification->audience->label(),
            'category' => $notification->category->value,
            'category_label' => $notification->category->label(),
            'icon' => $notification->type->icon(),
            'title' => self::title($notification, $actorName, $data),
            'body' => self::body($notification, $data),
            'details' => self::details($notification, $data),
            'url' => $url,
            'action_label' => $navigable ? self::actionLabel($notification->type) : null,
            'requires_navigation' => $navigable,
            'group_count' => $notification->group_count,
            'read' => $notification->read_at !== null,
            'actor' => $actor,
            'created_at' => optional($notification->created_at)->toIso8601String(),
            'created_at_human' => optional($notification->created_at)->diffForHumans(),
            'created_at_absolute' => optional($notification->created_at)->format('M j, Y \a\t g:i A'),
        ];
    }

    /**
     * Human-readable label/value pairs shown when an inbox row is expanded.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{label: string, value: string}>
     */
    private static function details(Notification $notification, array $data): array
    {
        $labels = [
            'excerpt' => 'Content',
            'reason' => 'Reason',
            'notes' => 'Notes',
            'outcome' => 'Outcome',
            'expires_at' => 'Expires',
            'strikes' => 'Active strikes',
            'role' => 'Role',
            'target_name' => 'Target',
            'subject_label' => 'Subject',
            'device' => 'Device',
            'ip' => 'IP address',
            'attempts' => 'Failed attempts',
            'email' => 'Email address',
            'category' => 'Report category',
        ];

        $rows = [];

        foreach ($labels as $key => $label) {
            $value = $data[$key] ?? null;

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if (is_array($value)) {
                $value = implode(', ', array_filter(array_map(
                    fn ($part) => is_scalar($part) ? (string) $part : null,
                    $value
                )));
            } elseif (is_bool($value)) {
                $value = $value ? 'Yes' : 'No';
            }

            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            $rows[] = ['label' => $label, 'value' => $value];
        }

        if ($notification->group_count > 1) {
            $rows[] = [
                'label' => 'Grouped activity',
                'value' => $notification->group_count.' related events',
            ];
        }

        $rows[] = ['label' => 'Category', 'value' => $notification->category->label()];
        $rows[] = [
            'label' => 'Received',
            'value' => optional($notification->created_at)->format('M j, Y \a\t g:i A') ?? '—',
        ];

        return $rows;
    }

    /**
     * Notification destinations are stored as absolute URLs when the row is
     * created, which bakes in whatever host the actor was using (127.0.0.1,
     * a LAN address, the public domain). Returning only the path lets every
     * recipient open the link on the host they are already browsing.
     */
    private static function relativeUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'])) {
            return $url;
        }

        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return $path.$query;
    }

    private static function actionLabel(NotificationType $type): string
    {
        return match ($type) {
            NotificationType::BleepLiked,
            NotificationType::BleepCommented,
            NotificationType::CommentReplied,
            NotificationType::CommentLiked,
            NotificationType::BleepReposted,
            NotificationType::BleepShared,
            NotificationType::RepostLiked => 'View bleep',

            NotificationType::UserFollowed,
            NotificationType::UserUnfollowed,
            NotificationType::FollowRequested,
            NotificationType::FollowAccepted,
            NotificationType::ProfileVisited => 'View profile',

            NotificationType::ReportSubmitted,
            NotificationType::ReportReviewed => 'Open reports',

            NotificationType::SignedIn,
            NotificationType::SignedOut,
            NotificationType::FailedSignIn,
            NotificationType::PasswordChanged,
            NotificationType::EmailChanged,
            NotificationType::DeviceRemoved,
            NotificationType::SessionRevoked => 'Review account security',

            NotificationType::AdminBanIssued,
            NotificationType::AdminUnbanned,
            NotificationType::AdminRoleChanged,
            NotificationType::AdminWarningIssued => 'Open admin panel',

            NotificationType::ReportResolved,
            NotificationType::ContentRemoved,
            NotificationType::WarningIssued,
            NotificationType::AccountBanned,
            NotificationType::AccountUnbanned,
            NotificationType::RoleChanged => 'View account',
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function title(Notification $notification, string $actorName, array $data): string
    {
        $count = max(1, $notification->group_count);
        $role = (string) ($data['role'] ?? 'user');
        $target = (string) ($data['target_name'] ?? 'a user');
        $subject = (string) ($data['subject_label'] ?? 'content');
        $outcome = $data['outcome'] ?? null;
        $actionTaken = ! in_array($outcome, [null, '', 'none', 'no_action'], true);

        return match ($notification->type) {
            NotificationType::BleepLiked => self::aggregate($actorName, 'liked your bleep', $count),
            NotificationType::BleepCommented => self::aggregate($actorName, 'commented on your bleep', $count),
            NotificationType::CommentReplied => self::aggregate($actorName, 'replied to your comment', $count),
            NotificationType::CommentLiked => self::aggregate($actorName, 'liked your comment', $count),
            NotificationType::BleepReposted => self::aggregate($actorName, 'reposted your bleep', $count),
            NotificationType::BleepShared => self::aggregate($actorName, 'shared your bleep', $count),
            NotificationType::RepostLiked => self::aggregate($actorName, 'liked a bleep you reposted', $count),
            NotificationType::UserFollowed => "{$actorName} followed you",
            NotificationType::UserUnfollowed => "{$actorName} unfollowed you",
            NotificationType::FollowRequested => "{$actorName} requested to follow you",
            NotificationType::FollowAccepted => "{$actorName} accepted your follow request",
            NotificationType::ProfileVisited => "{$actorName} viewed your profile",
            NotificationType::ReportSubmitted => $count > 1
                ? "{$count} new reports need review"
                : 'A new report needs review',
            NotificationType::ReportReviewed => "{$actorName} resolved a report",
            NotificationType::ReportResolved => $actionTaken
                ? 'Your report was reviewed — action taken'
                : 'Your report was reviewed — no action needed',
            NotificationType::ContentRemoved => "Your {$subject} was removed",
            NotificationType::WarningIssued => 'You received a warning',
            NotificationType::AccountBanned => 'Your account was banned',
            NotificationType::AccountUnbanned => 'Your account was unbanned',
            NotificationType::RoleChanged => 'Your role is now '.ucfirst($role),
            NotificationType::SignedIn => 'New sign-in to your account',
            NotificationType::SignedOut => 'Your account was signed out',
            NotificationType::FailedSignIn => 'Repeated failed sign-ins on your account',
            NotificationType::PasswordChanged => 'Your password was changed',
            NotificationType::EmailChanged => 'Your email address was changed',
            NotificationType::DeviceRemoved => 'A device was removed from your account',
            NotificationType::SessionRevoked => 'A session was signed out',
            NotificationType::AdminBanIssued => "{$actorName} banned {$target}",
            NotificationType::AdminUnbanned => "{$actorName} unbanned {$target}",
            NotificationType::AdminRoleChanged => "{$actorName} changed {$target}'s role to ".ucfirst($role),
            NotificationType::AdminWarningIssued => "{$actorName} warned {$target}",
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function body(Notification $notification, array $data): ?string
    {
        $parts = match ($notification->type) {
            NotificationType::BleepLiked,
            NotificationType::BleepCommented,
            NotificationType::CommentReplied,
            NotificationType::CommentLiked,
            NotificationType::BleepReposted,
            NotificationType::BleepShared,
            NotificationType::RepostLiked => [$data['excerpt'] ?? null],

            NotificationType::WarningIssued,
            NotificationType::AccountBanned,
            NotificationType::ContentRemoved => [
                $data['reason'] ?? null,
                isset($data['expires_at']) ? 'Until '.$data['expires_at'] : null,
            ],

            NotificationType::ReportResolved => [$data['notes'] ?? null],

            NotificationType::SignedIn,
            NotificationType::SignedOut,
            NotificationType::DeviceRemoved,
            NotificationType::SessionRevoked => [
                $data['device'] ?? null,
                isset($data['ip']) ? 'IP '.$data['ip'] : null,
            ],

            NotificationType::FailedSignIn => [
                isset($data['attempts']) ? $data['attempts'].' failed attempts in the last hour' : null,
                isset($data['ip']) ? 'IP '.$data['ip'] : null,
            ],

            NotificationType::PasswordChanged => [
                'If this was not you, reset your password and review your devices.',
            ],

            NotificationType::EmailChanged => [
                isset($data['email']) ? 'Now set to '.$data['email'] : null,
                'If this was not you, secure your account and review your devices.',
            ],

            NotificationType::ReportSubmitted => [
                $data['excerpt'] ?? null,
                isset($data['category']) ? ucfirst((string) $data['category']) : null,
            ],

            NotificationType::AdminWarningIssued => [
                $data['reason'] ?? null,
                isset($data['strikes'])
                    ? $data['strikes'].' active '.($data['strikes'] === 1 ? 'strike' : 'strikes')
                    : null,
            ],

            default => [],
        };

        $parts = array_values(array_filter(array_map(
            fn ($part) => is_string($part) ? trim($part) : null,
            $parts
        )));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private static function aggregate(string $actorName, string $verb, int $count): string
    {
        if ($count < 2) {
            return "{$actorName} {$verb}";
        }

        return "{$actorName} and ".($count - 1)." others {$verb}";
    }
}
