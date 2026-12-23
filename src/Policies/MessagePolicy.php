<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Policies;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\InboxManager;

/**
 * Sent messages. A user may see, reply to and forward only a message they hold
 * a copy of; hidden messages are closed to everyone but moderators.
 */
class MessagePolicy
{
    public function view(Authenticatable $user, Message $message): bool
    {
        if ($message->isHidden()) {
            return false;
        }

        if ($message->isDraft()) {
            return (string) $message->sender_id === (string) $user->getAuthIdentifier();
        }

        return app(InboxManager::class)->holds($user->getAuthIdentifier(), $message);
    }

    public function reply(Authenticatable $user, Message $message): bool
    {
        return ! $message->isDraft() && $this->view($user, $message);
    }

    public function forward(Authenticatable $user, Message $message): bool
    {
        return $this->reply($user, $message);
    }

    /**
     * Hide, unhide or purge for everyone. Denied unless the app defines the
     * `moderateInbox` gate and it allows the user.
     */
    public function moderate(Authenticatable $user, Message $message): bool
    {
        $gate = app(Gate::class)->forUser($user);

        return $gate->has('moderateInbox') && $gate->allows('moderateInbox');
    }
}
