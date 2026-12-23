<?php

namespace App\Enums;

enum BleepVisibility: string
{
    case Everyone = 'everyone';
    case Followers = 'followers';
    case OnlyMe = 'only_me';

    public function label(): string
    {
        return match ($this) {
            self::Everyone => 'Everyone',
            self::Followers => 'Followers only',
            self::OnlyMe => 'Only me',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Everyone => 'globe',
            self::Followers => 'users',
            self::OnlyMe => 'lock',
        };
    }
}
