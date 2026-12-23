<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Enums;

use Kurt\Modules\Inbox\Support\Trans;

/**
 * System folders. Trash is virtual: a trashed entry keeps its real folder and
 * is marked by `deleted_at`, so restoring it needs no remembered origin.
 */
enum Folder: string
{
    case Inbox = 'inbox';
    case Sent = 'sent';
    case Drafts = 'drafts';
    case Trash = 'trash';
    case Junk = 'junk';
    case Archive = 'archive';

    public function getLabel(): string
    {
        return Trans::get('folders.'.$this->value);
    }

    /** Folders a user may move an entry into by hand. */
    public function isMoveTarget(): bool
    {
        return $this !== self::Drafts && $this !== self::Sent;
    }
}
