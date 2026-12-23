<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Decides who may write to whom. Bind your own class through the
 * `inbox.messaging_policy` config key, for example to keep messages inside a
 * tenant. Blocks and junk rules are applied separately by the Inbox service.
 */
interface MessagingPolicy
{
    public function canMessage(Model $from, Model $to): bool;
}
