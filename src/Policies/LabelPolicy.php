<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Kurt\Modules\Inbox\Models\Label;

class LabelPolicy
{
    public function delete(Authenticatable $user, Label $label): bool
    {
        return (string) $label->user_id === (string) $user->getAuthIdentifier();
    }
}
