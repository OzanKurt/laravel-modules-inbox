<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Exceptions;

final class TooManyMessages extends InboxException
{
    private int $retryAfter = 60;

    public static function retryAfter(int $seconds): self
    {
        $exception = new self(self::translate('too_many_messages'));
        $exception->retryAfter = max(1, $seconds);

        return $exception;
    }

    public function status(): int
    {
        return 429;
    }

    public function seconds(): int
    {
        return $this->retryAfter;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return ['Retry-After' => (string) $this->retryAfter];
    }
}
