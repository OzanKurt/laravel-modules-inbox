<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Draft;

/** A draft was created or updated. */
final class DraftSaved
{
    use Dispatchable;

    public function __construct(public readonly Draft $draft) {}
}
