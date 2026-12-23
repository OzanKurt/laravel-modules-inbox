<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Kurt\Modules\Inbox\Policies\Concerns\ChecksModeration;

/**
 * Junk and block rules in the admin. Users manage their own rules through the
 * Inbox service and the API, which scope every query to the caller.
 */
class BlockPolicy
{
    use ChecksModeration;

    public function view(Authenticatable $user, mixed $block = null): bool
    {
        return $this->moderates($user);
    }
}
