<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Block;

/** A user blocked another user. */
final class UserBlocked
{
    use Dispatchable;

    public function __construct(public readonly Block $block) {}
}
