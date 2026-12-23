<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * An unsent message. Same table as {@see Message}, scoped to `sent_at IS NULL`,
 * so route binding a draft never resolves a sent message and the draft gets
 * its own policy.
 */
class Draft extends Message
{
    protected static function booted(): void
    {
        static::addGlobalScope('draft', function (Builder $query): void {
            $query->whereNull($query->getModel()->qualifyColumn('sent_at'));
        });
    }

    /**
     * Media and other morph rows are keyed on the Message class, so attachments
     * uploaded to a draft stay attached once it is sent.
     */
    public function getMorphClass(): string
    {
        return (new Message)->getMorphClass();
    }

    public function toMessage(): Message
    {
        return Message::query()->whereKey($this->getKey())->firstOrFail();
    }
}
