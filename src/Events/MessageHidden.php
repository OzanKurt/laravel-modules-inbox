<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Message;

/** Moderation hid a message from every participant. */
final class MessageHidden
{
    use Dispatchable;

    public function __construct(public readonly Message $message) {}
}
