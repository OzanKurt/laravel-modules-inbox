<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Label;

/** A user created a label. */
final class LabelCreated
{
    use Dispatchable;

    public function __construct(public readonly Label $label) {}
}
