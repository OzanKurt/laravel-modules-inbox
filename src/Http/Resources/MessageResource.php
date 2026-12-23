<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Models\Recipient;
use Kurt\Modules\Inbox\Support\Participants;

/**
 * A message as the requesting user may see it: recipients are filtered with
 * {@see Message::recipientsVisibleTo()}, so other people's bcc never appears.
 *
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Message $message */
        $message = $this->resource;
        /** @var int|string|null $viewerId */
        $viewerId = $request->user()?->getAuthIdentifier();
        $isAuthor = $viewerId !== null && (string) $message->sender_id === (string) $viewerId;

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'parent_id' => $message->parent_id,
            'forwarded_from_id' => $message->forwarded_from_id,
            'subject' => $message->subject,
            'body' => $message->body,
            'body_format' => $message->body_format->value,
            'body_source' => $this->when($isAuthor && $message->isDraft(), $message->body_source),
            'preview' => $message->preview,
            'sender' => Participants::present($message->sender),
            'recipients' => $message->recipientsVisibleTo($viewerId)
                ->map(fn (Recipient $recipient): array => [
                    'type' => $recipient->type->value,
                    'user' => Participants::present($recipient->user),
                ])
                ->values()
                ->all(),
            'attachments' => AttachmentResource::collection($message->getMedia(Message::attachmentCollection()))->resolve($request),
            'is_draft' => $message->isDraft(),
            'sent_at' => $message->sent_at?->toIso8601String(),
            'created_at' => $message->created_at->toIso8601String(),
        ];
    }
}
