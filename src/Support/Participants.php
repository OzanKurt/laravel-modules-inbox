<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Database\Eloquent\Model;
use Kurt\Modules\Inbox\Contracts\InboxParticipant;

/**
 * Presents a user for API payloads, events and notifications: id, name and
 * avatar only, never an email address unless the model has no name.
 */
final class Participants
{
    /**
     * @return array{id: int|string, name: string, avatar_url: string|null}|null
     */
    public static function present(?Model $user): ?array
    {
        if ($user === null) {
            return null;
        }

        /** @var int|string $key */
        $key = $user->getKey();

        if ($user instanceof InboxParticipant) {
            return ['id' => $key, 'name' => $user->getInboxDisplayName(), 'avatar_url' => $user->getInboxAvatarUrl()];
        }

        $name = $user->getAttribute('name');

        return [
            'id' => $key,
            'name' => is_string($name) && $name !== '' ? $name : (string) $key,
            'avatar_url' => null,
        ];
    }
}
