<?php

namespace App\Services\Chat;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Shared search/filter rules for conversation history and the pinned list.
 *
 * Keeping both endpoints on one filter means the Pinned tab and the regular
 * search accept the same term, type and date parameters and can never drift.
 */
class MessageFilter
{
    /**
     * @var array<int, string>
     */
    public const TYPES = ['all', 'text', 'voice', 'images', 'videos', 'files', 'links'];

    public static function hasCriteria(Request $request): bool
    {
        $term = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'all');
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));

        return $term !== ''
            || $type !== 'all'
            || self::isDate($from)
            || self::isDate($to)
            || $request->boolean('pinned');
    }

    public static function apply(Builder $query, Request $request): Builder
    {
        $term = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'all');
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));

        if ($term !== '') {
            $escaped = str_replace(['%', '_'], ['\\%', '\\_'], $term);

            $query->where(function ($search) use ($escaped) {
                $search->where('body', 'like', '%'.$escaped.'%')
                    ->orWhereHas('mediaItems', function ($media) use ($escaped) {
                        $media->where('media_path', 'like', '%'.$escaped.'%');
                    });
            });
        }

        match ($type) {
            'text' => $query->whereNotNull('body')->where('body', '!=', ''),
            'voice' => $query->whereHas('mediaItems', function ($media) {
                $media->where('media_kind', 'voice');
            }),
            'images' => $query->whereHas('mediaItems', function ($media) {
                $media->where('media_type', 'like', 'image/%');
            }),
            'videos' => $query->whereHas('mediaItems', function ($media) {
                $media->where('media_type', 'like', 'video/%');
            }),
            'files' => $query->whereHas('mediaItems', function ($media) {
                $media->where('media_type', 'not like', 'image/%')
                    ->where('media_type', 'not like', 'video/%')
                    ->where('media_type', 'not like', 'audio/%');
            }),
            'links' => $query->where('body', 'like', '%http%'),
            default => null,
        };

        if (self::isDate($from)) {
            $query->whereDate('created_at', '>=', $from);
        }

        if (self::isDate($to)) {
            $query->whereDate('created_at', '<=', $to);
        }

        if ($request->boolean('pinned')) {
            $query->whereNotNull('pinned_at');
        }

        return $query;
    }

    private static function isDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }
}
