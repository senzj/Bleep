<?php

namespace App\Http\Controllers;

use App\Models\UserPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UserPreferencesController extends Controller
{
    private const VALID_KEYS = [
        'nav_layout',
        'nav_fab_position',
        'nav_mobile_mode',
        'theme',
        'audio_player_style',
        'video_skip_seconds',
        'video_hold_speed',
        'show_nsfw',
        'blur_nsfw_media',
        'show_reposts_in_feed',
        'show_anonymous_bleeps',
        'show_anonymous_comments',
        'default_feed_sort',
        'bleeps_per_page',
        'media_offscreen',
        'media_downloads',
        'resume_media_on_view',
        'remember_media_position',
        'autoplay_videos',
        'recieve_notification_sound',
        'send_notification_sound',
        'private_profile',
        'block_new_followers',
        'hide_online_status',
        'hide_activity',
        'follower_list_visibility',
        'dm_privacy',
        'notify_likes',
        'notify_comments',
        'notify_mentions',
        'notify_replies',
        'notify_comment_likes',
        'notify_reposts',
        'notify_shares',
        'notify_repost_likes',
        'notify_follows',
        'notify_unfollows',
        'notify_profile_visits',
        'notify_report_updates',
        'notify_moderation',
        'notify_account',
        'notify_staff_reports',
        'notify_staff_audit',
    ];

    private const BOOLEAN_KEYS = [
        'show_nsfw',
        'blur_nsfw_media',
        'show_reposts_in_feed',
        'show_anonymous_bleeps',
        'show_anonymous_comments',
        'media_downloads',
        'resume_media_on_view',
        'remember_media_position',
        'autoplay_videos',
        'private_profile',
        'block_new_followers',
        'hide_online_status',
        'hide_activity',
        'notify_likes',
        'notify_comments',
        'notify_mentions',
        'notify_replies',
        'notify_comment_likes',
        'notify_reposts',
        'notify_shares',
        'notify_repost_likes',
        'notify_follows',
        'notify_unfollows',
        'notify_profile_visits',
        'notify_report_updates',
        'notify_moderation',
        'notify_account',
        'notify_staff_reports',
        'notify_staff_audit',
    ];

    private const SOUND_KEYS = [
        'recieve_notification_sound',
        'send_notification_sound',
    ];

    private const AUDIO_EXTENSIONS = ['mp3', 'wav', 'ogg', 'webm', 'm4a'];

    // ── Public API ────────────────────────────────────────────────────────────

    public function index(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'preferences' => $user->getPreferences(),
            'sounds' => self::availableSounds(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'in:'.implode(',', self::VALID_KEYS)],
            'value' => ['required'],
        ]);

        $key = $validated['key'];
        $value = $validated['value'];

        $error = $this->validateValue($key, $value);
        if ($error) {
            return response()->json(['success' => false, 'error' => $error], 422);
        }

        $preferences = $this->userPreferences();
        $preferences->update([$key => $this->castValue($key, $value)]);

        return response()->json([
            'success' => true,
            'key' => $key,
            'value' => $preferences->fresh()->{$key},
        ]);
    }

    public function batchUpdate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.nav_layout' => ['sometimes', 'string', 'in:horizontal,vertical'],
            'preferences.nav_fab_position' => ['sometimes', 'string', 'in:top-left,top-right,bottom-left,bottom-right'],
            'preferences.nav_mobile_mode' => ['sometimes', 'string', 'in:fab,bottom'],
            'preferences.theme' => ['sometimes', 'string', 'max:50'],
            'preferences.audio_player_style' => ['sometimes', 'string', 'in:default,player,compact,wave,retro'],
            'preferences.video_skip_seconds' => ['sometimes', 'integer', 'in:5,10,15,30'],
            'preferences.video_hold_speed' => ['sometimes', 'numeric', 'in:2,3,3.5,4'],
            'preferences.show_nsfw' => ['sometimes', 'boolean'],
            'preferences.blur_nsfw_media' => ['sometimes', 'boolean'],
            'preferences.show_reposts_in_feed' => ['sometimes', 'boolean'],
            'preferences.show_anonymous_bleeps' => ['sometimes', 'boolean'],
            'preferences.show_anonymous_comments' => ['sometimes', 'boolean'],
            'preferences.default_feed_sort' => ['sometimes', 'string', 'in:newest,popular,following'],
            'preferences.bleeps_per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'preferences.media_offscreen' => ['sometimes', 'string', 'in:pause,background,pip'],
            'preferences.media_downloads' => ['sometimes', 'boolean'],
            'preferences.resume_media_on_view' => ['sometimes', 'boolean'],
            'preferences.remember_media_position' => ['sometimes', 'boolean'],
            'preferences.autoplay_videos' => ['sometimes', 'boolean'],
            'preferences.recieve_notification_sound' => ['sometimes', 'string', 'max:255'],
            'preferences.send_notification_sound' => ['sometimes', 'string', 'max:255'],
            'preferences.private_profile' => ['sometimes', 'boolean'],
            'preferences.block_new_followers' => ['sometimes', 'boolean'],
            'preferences.hide_online_status' => ['sometimes', 'boolean'],
            'preferences.hide_activity' => ['sometimes', 'boolean'],
            'preferences.follower_list_visibility' => ['sometimes', 'string', 'in:everyone,friends,only_me'],
            'preferences.dm_privacy' => ['sometimes', 'string', 'in:everyone,followers,friends'],
            'preferences.notify_likes' => ['sometimes', 'boolean'],
            'preferences.notify_comments' => ['sometimes', 'boolean'],
            'preferences.notify_mentions' => ['sometimes', 'boolean'],
            'preferences.notify_replies' => ['sometimes', 'boolean'],
            'preferences.notify_comment_likes' => ['sometimes', 'boolean'],
            'preferences.notify_reposts' => ['sometimes', 'boolean'],
            'preferences.notify_shares' => ['sometimes', 'boolean'],
            'preferences.notify_repost_likes' => ['sometimes', 'boolean'],
            'preferences.notify_follows' => ['sometimes', 'boolean'],
            'preferences.notify_unfollows' => ['sometimes', 'boolean'],
            'preferences.notify_profile_visits' => ['sometimes', 'boolean'],
            'preferences.notify_report_updates' => ['sometimes', 'boolean'],
            'preferences.notify_moderation' => ['sometimes', 'boolean'],
            'preferences.notify_account' => ['sometimes', 'boolean'],
            'preferences.notify_staff_reports' => ['sometimes', 'boolean'],
            'preferences.notify_staff_audit' => ['sometimes', 'boolean'],
        ]);

        $preferences = $this->userPreferences();
        $preferences->update($validated['preferences']);

        return response()->json([
            'success' => true,
            'preferences' => $preferences->fresh(),
        ]);
    }

    public function uploadSound(Request $request): JsonResponse
    {
        $request->validate([
            'sound' => ['required', 'file', 'mimes:mp3,wav,ogg,webm,m4a', 'max:5120'],
        ]);

        $file = $request->file('sound');
        $ext = strtolower($file->getClientOriginalExtension());
        $filename = 'user_'.Str::random(12).'.'.$ext;
        $path = $file->storeAs('sounds', $filename, 'public');

        return response()->json([
            'success' => true,
            'filename' => $filename,
            'path' => '/storage/'.$path,
            'name' => self::humaniseName(pathinfo($filename, PATHINFO_FILENAME)),
            'source' => 'uploaded',
            'category' => 'custom',
            'ext' => $ext,
        ], 201);
    }

    // ── Sound helpers ─────────────────────────────────────────────────────────

    public static function availableSounds(): array
    {
        return [
            'system' => self::scanSystemSounds(),
            'uploaded' => self::scanUploadedSounds(),
        ];
    }

    public static function scanSystemSounds(): array
    {
        $sounds = [];

        foreach (['effects', 'notifications'] as $category) {
            $dir = public_path("sounds/{$category}");

            if (! is_dir($dir)) {
                continue;
            }

            foreach (new \DirectoryIterator($dir) as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $ext = strtolower($file->getExtension());

                if (! in_array($ext, self::AUDIO_EXTENSIONS)) {
                    continue;
                }

                $sounds[] = [
                    'source' => 'system',
                    'category' => $category,
                    'name' => self::humaniseName(pathinfo($file->getFilename(), PATHINFO_FILENAME)),
                    'filename' => $file->getFilename(),
                    'path' => "/sounds/{$category}/{$file->getFilename()}",
                    'ext' => $ext,
                ];
            }
        }

        usort($sounds, fn ($a, $b) => [$a['category'], $a['name']] <=> [$b['category'], $b['name']]);

        return $sounds;
    }

    public static function scanUploadedSounds(): array
    {
        $disk = Storage::disk('public');

        if (! $disk->exists('sounds')) {
            return [];
        }

        return collect($disk->files('sounds'))
            ->filter(function (string $path) {
                $filename = basename($path);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                return in_array($ext, self::AUDIO_EXTENSIONS)
                    && preg_match('/^user_[a-zA-Z0-9]+\.[a-z0-9]+$/', $filename);
            })
            ->map(function (string $path) {
                $filename = basename($path);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                return [
                    'source' => 'uploaded',
                    'category' => 'custom',
                    'name' => self::humaniseName(pathinfo($filename, PATHINFO_FILENAME)),
                    'filename' => $filename,
                    'path' => '/storage/'.$path,
                    'ext' => $ext,
                ];
            })
            ->values()
            ->all();
    }

    public static function humaniseName(string $stem): string
    {
        return ucwords(str_replace(['-', '_'], ' ', $stem));
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function userPreferences(): UserPreferences
    {
        $user = Auth::user();

        return $user->preferences
            ?? $user->preferences()->create(UserPreferences::defaults());
    }

    private function validateValue(string $key, mixed $value): ?string
    {
        return match (true) {
            $key === 'nav_layout' => in_array($value, ['horizontal', 'vertical'])
                    ? null : 'Invalid nav layout value',

            $key === 'nav_fab_position' => in_array($value, ['top-left', 'top-right', 'bottom-left', 'bottom-right'], true)
                    ? null : 'Invalid menu button position',

            $key === 'nav_mobile_mode' => in_array($value, ['fab', 'bottom'], true)
                    ? null : 'Invalid mobile navigation mode',

            $key === 'audio_player_style' => in_array($value, ['default', 'player', 'compact', 'wave', 'retro'], true)
                    ? null : 'Invalid audio player style',

            $key === 'video_skip_seconds' => in_array((int) $value, [5, 10, 15, 30], true)
                    ? null : 'Invalid video skip step',

            $key === 'video_hold_speed' => in_array((float) $value, [2.0, 3.0, 3.5, 4.0], true)
                    ? null : 'Invalid video hold speed',

            $key === 'default_feed_sort' => in_array($value, ['newest', 'popular', 'following'])
                    ? null : 'Invalid feed sort value',

            $key === 'bleeps_per_page' => ((int) $value >= 1 && (int) $value <= 100)
                    ? null : 'bleeps_per_page must be between 1 and 100',

            $key === 'media_offscreen' => in_array($value, ['pause', 'background', 'pip'], true)
                    ? null : 'Invalid media off-screen behaviour',

            $key === 'follower_list_visibility' => in_array($value, ['everyone', 'friends', 'only_me'], true)
                    ? null : 'Invalid follower list visibility',

            $key === 'dm_privacy' => in_array($value, ['everyone', 'followers', 'friends'], true)
                    ? null : 'Invalid direct message privacy',

            in_array($key, self::SOUND_KEYS) => ($value === 'none' || $this->isValidSoundPath((string) $value))
                    ? null : 'Invalid sound path',

            default => null,
        };
    }

    private function castValue(string $key, mixed $value): mixed
    {
        if (in_array($key, self::BOOLEAN_KEYS)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        if ($key === 'bleeps_per_page') {
            return (int) $value;
        }

        if ($key === 'video_skip_seconds') {
            return (int) $value;
        }

        if ($key === 'video_hold_speed') {
            return (float) $value;
        }

        return (string) $value;
    }

    private function isValidSoundPath(string $path): bool
    {
        if (preg_match('#^/sounds/(effects|notifications)/([^/]+)$#', $path, $m)) {
            return file_exists(public_path("sounds/{$m[1]}/{$m[2]}"));
        }

        if (preg_match('#^/storage/sounds/(user_[a-zA-Z0-9]+\.[a-z0-9]+)$#', $path, $m)) {
            return Storage::disk('public')->exists("sounds/{$m[1]}");
        }

        return false;
    }
}
