<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Enums;

enum EntryRole: string
{
    case Sender = 'sender';
    case Recipient = 'recipient';
}
