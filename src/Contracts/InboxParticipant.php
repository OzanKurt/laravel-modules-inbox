<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Contracts;

/**
 * Implemented by the app's User model (usually through the IsInboxParticipant
 * trait) so the inbox can show a name and avatar without knowing the model.
 */
interface InboxParticipant
{
    /**
     * @return int|string
     */
    public function getKey();

    public function getInboxDisplayName(): string;

    public function getInboxAvatarUrl(): ?string;
}
