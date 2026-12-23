<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Database\Eloquent\Model;
use Kurt\Modules\Inbox\Contracts\MessagingPolicy;

/** Default messaging policy: any user may write to any user. */
final class AllowAllMessaging implements MessagingPolicy
{
    public function canMessage(Model $from, Model $to): bool
    {
        return true;
    }
}
