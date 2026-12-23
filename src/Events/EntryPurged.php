<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Entry;

/** A participant deleted their copy for good. */
final class EntryPurged
{
    use Dispatchable;

    public function __construct(public readonly Entry $entry) {}
}
