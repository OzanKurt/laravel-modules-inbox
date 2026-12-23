<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The inbox routes sit behind the auth middleware and the user is the
 * configured Eloquent user model; this narrows the type for the domain API.
 */
trait InteractsWithInboxUser
{
    protected function inboxUser(Request $request): Model
    {
        $user = $request->user();

        assert($user instanceof Model);

        return $user;
    }
}
