<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A draft was deleted by its author. */
final class DraftDiscarded
{
    use Dispatchable;

    public function __construct(public readonly int $draftId, public readonly int|string $authorId) {}
}
