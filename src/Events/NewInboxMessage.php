<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Support\Participants;

/**
 * A message arrived in one recipient's mailbox. Broadcast on that recipient's
 * private channel when `inbox.broadcasting.enabled` is true. The payload is
 * built for that recipient only: a preview, no body and no recipient list, so
 * it can never reveal bcc addressees.
 */
final class NewInboxMessage implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly Entry $entry) {}

    public function broadcastWhen(): bool
    {
        return (bool) config('inbox.broadcasting.enabled', false);
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('inbox.user.'.$this->entry->user_id)];
    }

    public function broadcastAs(): string
    {
        return 'inbox.message';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $message = $this->entry->message;

        return [
            'entry_id' => $this->entry->id,
            'message_id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'folder' => $this->entry->folder->value,
            'subject' => $message->subject,
            'preview' => $message->preview,
            'sender' => Participants::present($message->sender),
            'sent_at' => $message->sent_at?->toIso8601String(),
        ];
    }
}
