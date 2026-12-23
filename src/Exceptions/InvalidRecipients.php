<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Exceptions;

final class InvalidRecipients extends InboxException
{
    public static function make(string $detail = ''): self
    {
        return new self(trim(self::translate('invalid_recipients').' '.$detail));
    }

    public function status(): int
    {
        return 422;
    }
}
