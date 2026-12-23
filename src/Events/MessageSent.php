<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Message;

/** A message left the drafts. Server-side only: listeners may read every recipient, bcc included, so never broadcast or return this payload to a participant. */
final class MessageSent
{
    use Dispatchable;

    public function __construct(public readonly Message $message) {}
}
