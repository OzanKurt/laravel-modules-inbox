<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Message;

/** A file was removed from a draft. */
final class AttachmentRemoved
{
    use Dispatchable;

    public function __construct(public readonly Message $message, public readonly int $mediaId) {}
}
