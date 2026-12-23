<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Message;

/** Moderation made a hidden message visible again. */
final class MessageUnhidden
{
    use Dispatchable;

    public function __construct(public readonly Message $message) {}
}
