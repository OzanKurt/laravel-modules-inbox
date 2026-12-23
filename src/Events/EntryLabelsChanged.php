<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Entry;

/** Labels were added to or removed from a mailbox entry. */
final class EntryLabelsChanged
{
    use Dispatchable;

    public function __construct(public readonly Entry $entry) {}
}
