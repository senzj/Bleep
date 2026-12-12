<?php

use App\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

Broadcast::routes(['middleware' => ['web', 'auth']]);

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('conversation.{conversationId}', function ($user, $conversationId) {
    return Conversation::find($conversationId)?->hasAccessFor($user) ?? false;
});

Broadcast::channel('conversation-online.{conversationId}', function ($user, $conversationId) {
    $conversation = Conversation::find($conversationId);

    if (! $conversation?->hasAccessFor($user)) {
        return false;
    }

    return [
        'id' => $user->id,
        'username' => $user->username,
        'dname' => $user->dname,
    ];
});
