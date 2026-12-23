<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Requests\DraftRequest;
use Kurt\Modules\Inbox\Http\Resources\MessageResource;
use Kurt\Modules\Inbox\Models\Draft;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\InboxManager;

final class DraftController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(private readonly InboxManager $inbox) {}

    public function store(DraftRequest $request): JsonResponse
    {
        $draft = $this->inbox->saveDraft($this->inboxUser($request), $request->composition());

        return $this->respondCreated(MessageResource::make($this->load($draft)));
    }

    public function show(Draft $draft): JsonResponse
    {
        $this->authorizeOrNotFound('view', $draft);

        return $this->respond(MessageResource::make($this->load($draft)));
    }

    /**
     * Autosave. Fields left out keep their stored value, so a client can send
     * only what changed.
     */
    public function update(DraftRequest $request, Draft $draft): JsonResponse
    {
        $this->authorizeOrNotFound('update', $draft);

        $data = $request->composition();
        $recipients = $draft->recipients()->get();

        foreach (['to', 'cc', 'bcc'] as $type) {
            if (! array_key_exists($type, $data)) {
                $data[$type] = $recipients->filter(fn ($r): bool => $r->type->value === $type)->pluck('user_id')->all();
            }
        }

        $data['subject'] ??= $draft->subject;
        $data['body'] ??= $draft->body_source ?? $draft->body;
        $data['format'] ??= $draft->body_format->value;

        $draft = $this->inbox->saveDraft($this->inboxUser($request), $data, $draft);

        return $this->respond(MessageResource::make($this->load($draft)));
    }

    public function destroy(Request $request, Draft $draft): JsonResponse
    {
        $this->authorizeOrNotFound('delete', $draft);
        $this->inbox->discardDraft($this->inboxUser($request), $draft);

        return $this->respondNoContent();
    }

    public function send(Request $request, Draft $draft): JsonResponse
    {
        $this->authorizeOrNotFound('send', $draft);
        $message = $this->inbox->sendDraft($this->inboxUser($request), $draft);

        return $this->respond(MessageResource::make($message->load(['sender', 'recipients.user', 'media'])));
    }

    private function load(Message $message): Message
    {
        return $message->load(['sender', 'recipients.user', 'media']);
    }
}
