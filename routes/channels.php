<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Broadcast;

// Each user listens on their own channel only.
Broadcast::channel('inbox.user.{userId}', function ($user, int|string $userId): bool {
    return (string) $user->getAuthIdentifier() === (string) $userId;
});
