<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Requests\UpdateEntryRequest;
use Kurt\Modules\Inbox\Http\Resources\EntryResource;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Support\InboxManager;

final class EntryController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(private readonly InboxManager $inbox) {}

    public function show(Entry $entry): JsonResponse
    {
        $this->authorizeOrNotFound('view', $entry);

        return $this->respond(EntryResource::make($this->load($entry))->full());
    }

    /** Move, mark read/unread, star and relabel in one call. */
    public function update(UpdateEntryRequest $request, Entry $entry): JsonResponse
    {
        $this->authorizeOrNotFound('update', $entry);

        $data = $request->validated();

        if (isset($data['folder']) && is_string($data['folder'])) {
            $this->inbox->move($entry, Folder::from($data['folder']));
        }

        if (array_key_exists('read', $data)) {
            $this->inbox->markRead($entry, $request->boolean('read'));
        }

        if (array_key_exists('starred', $data)) {
            $this->inbox->star($entry, $request->boolean('starred'));
        }

        if (isset($data['labels']) && is_array($data['labels'])) {
            /** @var list<int> $labels */
            $labels = array_values($data['labels']);
            $this->inbox->syncLabels($entry, $labels);
        }

        return $this->respond(EntryResource::make($this->load($entry))->full());
    }

    /** Move to the trash (a draft entry is discarded). */
    public function destroy(Entry $entry): JsonResponse
    {
        $this->authorizeOrNotFound('delete', $entry);
        $this->inbox->trash($entry);

        return $this->respondNoContent();
    }

    public function restore(Entry $entry): JsonResponse
    {
        $this->authorizeOrNotFound('restore', $entry);
        $this->inbox->restore($entry);

        return $this->respond(EntryResource::make($this->load($entry))->full());
    }

    public function purge(Entry $entry): JsonResponse
    {
        $this->authorizeOrNotFound('purge', $entry);
        $this->inbox->purge($entry);

        return $this->respondNoContent();
    }

    private function load(Entry $entry): Entry
    {
        return $entry->load(['message.sender', 'message.recipients.user', 'message.media', 'labels']);
    }
}
