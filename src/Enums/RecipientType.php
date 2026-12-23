<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Enums;

use Kurt\Modules\Inbox\Support\Trans;

enum RecipientType: string
{
    case To = 'to';
    case Cc = 'cc';
    case Bcc = 'bcc';

    public function getLabel(): string
    {
        return Trans::get('recipient_types.'.$this->value);
    }
}
