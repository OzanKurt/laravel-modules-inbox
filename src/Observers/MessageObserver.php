<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Observers;

use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\UnreadCounts;

/**
 * A hidden, deleted or restored message changes what every participant
 * counts as unread, so forget each participant's cached counts. Content edits
 * (drafts) do not touch the counts.
 */
final class MessageObserver
{
    public function __construct(private readonly UnreadCounts $unread) {}

    public function updated(Message $message): void
    {
        if ($message->wasChanged(['hidden_at', 'sent_at'])) {
            $this->forgetParticipants($message);
        }
    }

    public function deleting(Message $message): void
    {
        $this->forgetParticipants($message);
    }

    public function restored(Message $message): void
    {
        $this->forgetParticipants($message);
    }

    private function forgetParticipants(Message $message): void
    {
        Entry::withTrashed()
            ->where('message_id', $message->getKey())
            ->pluck('user_id')
            ->unique()
            ->each(fn (int|string $userId) => $this->unread->forget($userId));
    }
}
