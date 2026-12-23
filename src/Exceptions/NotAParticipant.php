<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Exceptions;

final class NotAParticipant extends InboxException
{
    public static function make(string $detail = ''): self
    {
        return new self(trim(self::translate('not_a_participant').' '.$detail));
    }

    public function status(): int
    {
        return 403;
    }
}
