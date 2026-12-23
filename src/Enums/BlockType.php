<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Enums;

use Kurt\Modules\Inbox\Support\Trans;

enum BlockType: string
{
    /** Later messages from the user land in the junk folder. */
    case Junk = 'junk';

    /** Later messages from the user are not delivered at all. */
    case Block = 'block';

    public function getLabel(): string
    {
        return Trans::get('block_types.'.$this->value);
    }
}
