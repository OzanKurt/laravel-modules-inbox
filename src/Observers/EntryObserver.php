<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Observers;

use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Support\UnreadCounts;

/** Forgets the owner's cached unread counts whenever an entry changes. */
final class EntryObserver
{
    public function __construct(private readonly UnreadCounts $unread) {}

    public function saved(Entry $entry): void
    {
        $this->unread->forget($entry->user_id);
    }

    public function deleted(Entry $entry): void
    {
        $this->unread->forget($entry->user_id);
    }

    public function restored(Entry $entry): void
    {
        $this->unread->forget($entry->user_id);
    }
}
