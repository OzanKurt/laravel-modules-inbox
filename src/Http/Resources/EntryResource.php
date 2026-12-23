<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Label;
use Kurt\Modules\Inbox\Support\Participants;

/**
 * A mailbox entry. Folder listings get a summary (no body, no recipients);
 * single-entry and conversation views embed the full {@see MessageResource}.
 *
 * @mixin Entry
 */
class EntryResource extends JsonResource
{
    public bool $full = false;

    public function full(bool $full = true): static
    {
        $this->full = $full;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Entry $entry */
        $entry = $this->resource;
        $message = $entry->message;

        return [
            'id' => $entry->id,
            'conversation_id' => $entry->conversation_id,
            'folder' => $entry->currentFolder()->value,
            'role' => $entry->role->value,
            'read' => ! $entry->isUnread(),
            'starred' => $entry->starred,
            'labels' => $entry->labels->map(fn (Label $label): array => [
                'id' => $label->id,
                'name' => $label->name,
                'color' => $label->color,
            ])->values()->all(),
            'message' => $this->full
                ? MessageResource::make($message)->resolve($request)
                : [
                    'id' => $message->id,
                    'subject' => $message->subject,
                    'preview' => $message->preview,
                    'sender' => Participants::present($message->sender),
                    'is_draft' => $message->isDraft(),
                    'sent_at' => $message->sent_at?->toIso8601String(),
                ],
        ];
    }
}
