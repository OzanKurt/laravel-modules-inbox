<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Policies\Concerns;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Admin abilities. Every one of them asks the `moderateInbox` gate, which the
 * module defines as deny-all unless the app defines its own. The methods cover
 * every ability Filament checks, so its strict authorization mode works.
 */
trait ChecksModeration
{
    public function viewAny(Authenticatable $user): bool
    {
        return $this->moderates($user);
    }

    public function create(Authenticatable $user): bool
    {
        return false;
    }

    public function update(Authenticatable $user, mixed $record = null): bool
    {
        return false;
    }

    public function replicate(Authenticatable $user, mixed $record = null): bool
    {
        return false;
    }

    public function reorder(Authenticatable $user): bool
    {
        return false;
    }

    public function delete(Authenticatable $user, mixed $record = null): bool
    {
        return $this->moderates($user);
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return $this->moderates($user);
    }

    public function forceDelete(Authenticatable $user, mixed $record = null): bool
    {
        return $this->moderates($user);
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        return $this->moderates($user);
    }

    public function restore(Authenticatable $user, mixed $record = null): bool
    {
        return $this->moderates($user);
    }

    public function restoreAny(Authenticatable $user): bool
    {
        return $this->moderates($user);
    }

    protected function moderates(Authenticatable $user): bool
    {
        $gate = app(Gate::class)->forUser($user);

        return $gate->has('moderateInbox') && $gate->allows('moderateInbox');
    }
}
