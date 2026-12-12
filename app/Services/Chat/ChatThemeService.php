<?php

namespace App\Services\Chat;

class ChatThemeService
{
    /**
     * @var list<string>
     */
    public const BACKGROUND_TYPES = ['plain', 'dots', 'grid', 'lines', 'gradient', 'image'];

    /**
     * @var list<string>
     */
    public const BUBBLE_STYLES = ['default', 'mint', 'grape', 'mono', 'ember'];

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'version' => 1,
            'background' => [
                'type' => 'plain',
                'color' => null,
                'gradient' => null,
                'image_path' => null,
            ],
            'bubbleStyle' => 'default',
        ];
    }

    /**
     * Merge an incoming document over the defaults and drop unknown keys.
     *
     * @param  array<string, mixed>  $theme
     * @return array<string, mixed>
     */
    public static function normalize(array $theme): array
    {
        $background = is_array($theme['background'] ?? null) ? $theme['background'] : [];
        $gradient = is_array($background['gradient'] ?? null) ? $background['gradient'] : null;

        return [
            'version' => 1,
            'background' => [
                'type' => in_array($background['type'] ?? null, self::BACKGROUND_TYPES, true)
                    ? $background['type']
                    : 'plain',
                'color' => self::hex($background['color'] ?? null),
                'gradient' => $gradient === null ? null : [
                    'angle' => max(0, min(360, (int) ($gradient['angle'] ?? 135))),
                    'from' => self::hex($gradient['from'] ?? null) ?? '#fef3c7',
                    'to' => self::hex($gradient['to'] ?? null) ?? '#f5d0a9',
                ],
                'image_path' => self::cleanString($background['image_path'] ?? null),
            ],
            'bubbleStyle' => in_array($theme['bubbleStyle'] ?? null, self::BUBBLE_STYLES, true)
                ? $theme['bubbleStyle']
                : 'default',
        ];
    }

    /**
     * @param  array<string, mixed>  $theme
     */
    public static function isValid(array $theme): bool
    {
        $background = $theme['background'] ?? null;

        if (! is_array($background)) {
            return false;
        }

        if (! in_array($background['type'] ?? null, self::BACKGROUND_TYPES, true)) {
            return false;
        }

        if (! in_array($theme['bubbleStyle'] ?? null, self::BUBBLE_STYLES, true)) {
            return false;
        }

        return true;
    }

    private static function hex(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return null;
        }

        return strtolower($value);
    }

    private static function cleanString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
