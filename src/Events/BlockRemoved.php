<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Block;

/** A junk or block rule was lifted. */
final class BlockRemoved
{
    use Dispatchable;

    public function __construct(public readonly Block $block) {}
}
