<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Resources\EntryResource;
use Kurt\Modules\Inbox\Models\Conversation;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Support\InboxManager;

final class ConversationController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(private readonly InboxManager $inbox) {}

    /**
     * The user's copies of a thread. A user who holds no copy gets a 404, so
     * the endpoint does not reveal which conversations exist.
     */
    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $entries = $this->inbox->conversation($this->inboxUser($request), $conversation);
        abort_if($entries->isEmpty(), 404);

        $entries->load('message.recipients.user');

        return $this->respond([
            'id' => $conversation->id,
            'subject' => $conversation->subject,
            'entries' => $entries->map(fn (Entry $entry): array => EntryResource::make($entry)->full()->resolve($request))->all(),
        ]);
    }
}
