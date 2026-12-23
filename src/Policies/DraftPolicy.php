<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Kurt\Modules\Inbox\Models\Draft;

/** Drafts belong to their author alone and only while unsent. */
class DraftPolicy
{
    public function view(Authenticatable $user, Draft $draft): bool
    {
        return $this->owns($user, $draft);
    }

    public function update(Authenticatable $user, Draft $draft): bool
    {
        return $this->owns($user, $draft);
    }

    public function delete(Authenticatable $user, Draft $draft): bool
    {
        return $this->owns($user, $draft);
    }

    public function send(Authenticatable $user, Draft $draft): bool
    {
        return $this->owns($user, $draft);
    }

    private function owns(Authenticatable $user, Draft $draft): bool
    {
        return $draft->isDraft() && (string) $draft->sender_id === (string) $user->getAuthIdentifier();
    }
}
