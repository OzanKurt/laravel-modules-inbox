<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Entry;

/** A mailbox entry was marked read. */
final class EntryMarkedRead
{
    use Dispatchable;

    public function __construct(public readonly Entry $entry) {}
}
