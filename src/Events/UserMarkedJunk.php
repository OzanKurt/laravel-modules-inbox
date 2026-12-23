<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Block;

/** A user routed another user to junk. */
final class UserMarkedJunk
{
    use Dispatchable;

    public function __construct(public readonly Block $block) {}
}
