<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Enums;

enum BodyFormat: string
{
    case Html = 'html';
    case Markdown = 'markdown';
}
