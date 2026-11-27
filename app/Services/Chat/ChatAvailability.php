<?php

namespace App\Services\Chat;

class ChatAvailability
{
    /**
     * Whether this deployment can actually deliver chat over Reverb.
     */
    public static function realtimeSupported(): bool
    {
        return config('broadcasting.default') === 'reverb'
            && filled(config('broadcasting.connections.reverb.key'));
    }

    /**
     * Chat navigation is shown unless the deployment turns it off or the host
     * has no realtime transport, which would leave the tab pointing at a dead
     * page.
     */
    public static function enabled(): bool
    {
        return (bool) config('features.chat', true) && static::realtimeSupported();
    }

    /**
     * Why chat is hidden, or null when it is available.
     */
    public static function reason(): ?string
    {
        if (static::enabled()) {
            return null;
        }

        if (! (bool) config('features.chat', true)) {
            return 'Chat is turned off in the system settings.';
        }

        return 'The server has no Reverb connection, so chat cannot run here.';
    }
}
