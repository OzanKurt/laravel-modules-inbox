<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A message row was hard-deleted because no participant holds it any more (or an admin purged it). */
final class MessageDeleted
{
    use Dispatchable;

    public function __construct(public readonly int $messageId, public readonly int $conversationId) {}
}
