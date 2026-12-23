<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Requests\ComposeRequest;
use Kurt\Modules\Inbox\Http\Requests\ForwardRequest;
use Kurt\Modules\Inbox\Http\Requests\ReplyRequest;
use Kurt\Modules\Inbox\Http\Resources\MessageResource;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\InboxManager;

final class MessageController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(private readonly InboxManager $inbox) {}

    public function store(ComposeRequest $request): JsonResponse
    {
        $message = $this->inbox->send($this->inboxUser($request), $request->composition());

        return $this->respondCreated(MessageResource::make($this->load($message)));
    }

    public function reply(ReplyRequest $request, Entry $entry): JsonResponse
    {
        $this->authorizeOrNotFound('view', $entry);
        $this->authorizeOrNotFound('reply', $entry->message);

        $message = $this->inbox->reply(
            $this->inboxUser($request),
            $entry,
            $request->composition(),
            $request->boolean('all'),
        );

        return $this->respondCreated(MessageResource::make($this->load($message)));
    }

    public function forward(ForwardRequest $request, Entry $entry): JsonResponse
    {
        $this->authorizeOrNotFound('view', $entry);
        $this->authorizeOrNotFound('forward', $entry->message);

        $message = $this->inbox->forward($this->inboxUser($request), $entry, $request->composition());

        return $this->respondCreated(MessageResource::make($this->load($message)));
    }

    private function load(Message $message): Message
    {
        return $message->load(['sender', 'recipients.user', 'media']);
    }
}
