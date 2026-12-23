<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Kurt\Modules\Inbox\Models\Message;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** A file was attached to a draft. */
final class AttachmentAdded
{
    use Dispatchable;

    public function __construct(public readonly Message $message, public readonly Media $media) {}
}
