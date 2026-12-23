<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Exceptions;

final class RecipientNotAllowed extends InboxException
{
    public static function make(string $detail = ''): self
    {
        return new self(trim(self::translate('recipient_not_allowed').' '.$detail));
    }

    public function status(): int
    {
        return 403;
    }
}
