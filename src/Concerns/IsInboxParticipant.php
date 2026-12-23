<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Label;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\InboxManager;

/**
 * Inbox relations and helpers for the app's User model.
 *
 * @mixin Model
 */
trait IsInboxParticipant
{
    /**
     * @return HasMany<Entry, $this>
     */
    public function inboxEntries(): HasMany
    {
        return $this->hasMany(Entry::class, 'user_id', $this->getKeyName());
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function inboxSentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id', $this->getKeyName());
    }

    /**
     * @return HasMany<Label, $this>
     */
    public function inboxLabels(): HasMany
    {
        return $this->hasMany(Label::class, 'user_id', $this->getKeyName());
    }

    /**
     * @return HasMany<Block, $this>
     */
    public function inboxBlocks(): HasMany
    {
        return $this->hasMany(Block::class, 'user_id', $this->getKeyName());
    }

    /**
     * @return array<string, int>
     */
    public function inboxUnreadCounts(): array
    {
        return app(InboxManager::class)->unreadCounts($this);
    }

    public function getInboxDisplayName(): string
    {
        $name = $this->getAttribute('name') ?? $this->getAttribute('email');

        return is_string($name) && $name !== '' ? $name : (string) $this->getKey();
    }

    public function getInboxAvatarUrl(): ?string
    {
        $value = $this->getAttribute('avatar_url') ?? $this->getAttribute('avatar');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
