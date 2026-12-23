<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Kurt\Modules\Inbox\Models\Entry;

/** A mailbox entry is visible to and changeable by its owner only. */
class EntryPolicy
{
    public function view(Authenticatable $user, Entry $entry): bool
    {
        return $this->owns($user, $entry) && ! $entry->message()->withTrashed()->whereNotNull('hidden_at')->exists();
    }

    public function update(Authenticatable $user, Entry $entry): bool
    {
        return $this->view($user, $entry);
    }

    public function delete(Authenticatable $user, Entry $entry): bool
    {
        return $this->owns($user, $entry);
    }

    public function restore(Authenticatable $user, Entry $entry): bool
    {
        return $this->owns($user, $entry);
    }

    public function purge(Authenticatable $user, Entry $entry): bool
    {
        return $this->owns($user, $entry);
    }

    private function owns(Authenticatable $user, Entry $entry): bool
    {
        return ! $entry->isPurged() && (string) $entry->user_id === (string) $user->getAuthIdentifier();
    }
}
