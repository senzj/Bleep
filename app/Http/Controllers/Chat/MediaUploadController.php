<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\MessageMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class MediaUploadController extends Controller
{
    /**
     * Fields the browser can read from an audio file's tags.
     *
     * @var list<string>
     */
    private const METADATA_FIELDS = ['title', 'artist', 'album', 'album_artist', 'year', 'genre', 'track'];

    public function store(Request $request): JsonResponse
    {
        @set_time_limit(0);

        $maxFileKb = (int) config('media.max_chat_file_kb', 2 * 1024 * 1024);

        $rules = [
            'file' => ['required', 'file', 'max:'.$maxFileKb, config('media.mimes_rule')],
            'media_kind' => ['nullable', 'in:media,audio,voice'],
            'media_duration' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'media_metadata' => ['nullable', 'array'],
        ];

        foreach (self::METADATA_FIELDS as $field) {
            $rules["media_metadata.{$field}"] = ['nullable', 'string', 'max:255'];
        }

        $validated = $request->validate($rules);

        $file = $validated['file'];
        $kind = $validated['media_kind'] ?? 'media';
        $duration = $validated['media_duration'] ?? null;
        $metadata = $this->normalizeMetadata($validated['media_metadata'] ?? []);
        $hash = $this->contentHash($file);

        // Uploading the exact same file again is common when a user re-sends a
        // track. Reuse the stored copy instead of writing a second one.
        $reusable = $hash ? $this->findReusableUpload($hash, $kind, $duration, $metadata) : null;

        if ($reusable) {
            return $this->respond($reusable, reused: true);
        }

        // A different encoding of the same song replaces the old copy only when
        // it is larger (our proxy for quality), so history keeps the best file
        // without keeping every version.
        if ($kind === 'audio' && $metadata) {
            $better = $this->replaceWithHigherQuality($file, $hash, $metadata, $duration);

            if ($better) {
                return $this->respond($better, reused: true);
            }
        }

        $path = $file->store($kind === 'voice' ? 'chat/voice' : 'chat/media', 'public');

        return $this->respond(
            $this->buildStoredMedia($path, $file, $kind, $duration, $metadata, $hash),
        );
    }

    /**
     * Cancel an upload that has not been attached to a message yet.
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'media_path' => ['required', 'string', 'max:255'],
        ]);

        $path = $validated['media_path'];

        abort_unless($this->isSafeChatMediaPath($path), 422);
        abort_unless(
            str_starts_with($path, 'chat/media/') || str_starts_with($path, 'chat/voice/'),
            422,
        );

        // A file that already belongs to a message must stay; only the orphan
        // left by a cancelled send is removed.
        if (MessageMedia::query()->where('media_path', $path)->exists()) {
            return response()->json(['deleted' => false]);
        }

        return response()->json([
            'deleted' => Storage::disk('public')->delete($path),
        ]);
    }

    private function isSafeChatMediaPath(string $path): bool
    {
        return $path !== ''
            && ! str_starts_with($path, '/')
            && ! str_contains($path, '..')
            && ! str_contains($path, "\0");
    }

    /**
     * @param  array<string, string|null>|null  $metadata
     */
    private function buildStoredMedia(
        string $path,
        UploadedFile $file,
        string $kind,
        ?int $duration,
        ?array $metadata,
        ?string $hash,
    ): array {
        return [
            'media_path' => $path,
            'media_url' => asset('storage/'.ltrim($path, '/')),
            'media_type' => $file->getMimeType(),
            'media_kind' => $kind,
            'media_duration' => $duration,
            'media_metadata' => $metadata,
            'content_hash' => $hash,
            'size' => $file->getSize(),
        ];
    }

    private function respond(array $media, bool $reused = false): JsonResponse
    {
        return response()->json([
            'data' => [
                ...$media,
                'reused' => $reused,
            ],
        ]);
    }

    private function contentHash(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        $hash = $path ? hash_file('sha256', $path) : false;

        return $hash === false ? null : $hash;
    }

    private function findReusableUpload(string $hash, string $kind, ?int $duration = null, ?array $metadata = null): ?array
    {
        $disk = Storage::disk('public');

        $candidate = MessageMedia::query()
            ->where('content_hash', $hash)
            ->where('media_kind', $kind)
            ->latest('id')
            ->first();

        if (! $candidate || ! $disk->exists($candidate->media_path)) {
            return null;
        }

        // A copy stored before tags were extracted can gain them on re-upload
        // without writing the file again.
        $updates = [];

        if ($candidate->media_duration === null && $duration !== null) {
            $updates['media_duration'] = $duration;
        }

        if (! $candidate->media_metadata && $metadata) {
            $updates['media_metadata'] = json_encode($metadata);
        }

        if ($updates !== []) {
            MessageMedia::query()
                ->where('media_path', $candidate->media_path)
                ->update([...$updates, 'updated_at' => now()]);
            $candidate->refresh();
        }

        return [
            'media_path' => $candidate->media_path,
            'media_url' => asset('storage/'.ltrim($candidate->media_path, '/')),
            'media_type' => $candidate->media_type,
            'media_kind' => $candidate->media_kind,
            'media_duration' => $candidate->media_duration,
            'media_metadata' => $candidate->media_metadata,
            'content_hash' => $candidate->content_hash,
        ];
    }

    /**
     * @param  array<string, string>  $metadata
     */
    private function replaceWithHigherQuality(
        UploadedFile $file,
        ?string $hash,
        array $metadata,
        ?int $duration,
    ): ?array {
        // Title and artist are the minimum identity needed to treat two files
        // as the same track. Without both, matching could merge unrelated audio.
        if (! $hash || empty($metadata['title']) || empty($metadata['artist'])) {
            return null;
        }

        $query = MessageMedia::query()
            ->where('media_kind', 'audio')
            ->whereNotNull('content_hash')
            ->where('content_hash', '!=', $hash);

        foreach (['title', 'artist', 'album'] as $field) {
            if (! empty($metadata[$field])) {
                $query->where("media_metadata->{$field}", $metadata[$field]);
            }
        }

        $candidate = $query->latest('id')->first();

        if (! $candidate) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($candidate->media_path)) {
            return null;
        }

        $existingSize = (int) $disk->size($candidate->media_path);

        // The stored copy is already the better one; keep it and skip a write.
        if ($file->getSize() <= $existingSize) {
            return $this->findReusableUpload((string) $candidate->content_hash, 'audio', $duration, $metadata);
        }

        $oldPath = $candidate->media_path;
        $newPath = $file->store('chat/media', 'public');

        // Repoint every message that used the old file before deleting it so no
        // bubble is left pointing at a missing upload.
        MessageMedia::query()
            ->where('media_path', $oldPath)
            ->update([
                'media_path' => $newPath,
                'media_type' => $file->getMimeType(),
                'media_duration' => $duration,
                'media_metadata' => json_encode($metadata),
                'content_hash' => $hash,
                'updated_at' => now(),
            ]);

        $disk->delete($oldPath);

        return [
            'media_path' => $newPath,
            'media_url' => asset('storage/'.ltrim($newPath, '/')),
            'media_type' => $file->getMimeType(),
            'media_kind' => 'audio',
            'media_duration' => $duration,
            'media_metadata' => $metadata,
            'content_hash' => $hash,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>|null
     */
    private function normalizeMetadata(array $metadata): ?array
    {
        $result = [];

        foreach (self::METADATA_FIELDS as $field) {
            $value = trim((string) ($metadata[$field] ?? ''));

            if ($value !== '') {
                $result[$field] = mb_substr($value, 0, 255);
            }
        }

        return $result === [] ? null : $result;
    }
}
