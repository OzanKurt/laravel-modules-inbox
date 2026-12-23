<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Models\Entry;

/** A mailbox entry moved between folders. */
final class EntryMoved
{
    use Dispatchable;

    public function __construct(public readonly Entry $entry, public readonly Folder $from, public readonly Folder $to) {}
}
