<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Resources\EntryResource;
use Kurt\Modules\Inbox\Support\InboxManager;

final class FolderController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(private readonly InboxManager $inbox) {}

    /**
     * The user's entries in a folder, newest first, cursor paginated.
     * Optional filters: `q` (search), `label` (label id), `starred`, `unread`.
     */
    public function index(Request $request, string $folder): JsonResponse
    {
        $folder = Folder::tryFrom($folder);
        abort_if($folder === null, 404);

        $data = $this->validate($request, [
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'label' => ['sometimes', 'integer'],
            'starred' => ['sometimes', 'boolean'],
            'unread' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $this->inboxUser($request);
        $term = is_string($data['q'] ?? null) ? $data['q'] : '';
        $query = $this->inbox->search($user, $term, $folder);

        if (isset($data['label'])) {
            $query->whereHas('labels', fn ($q) => $q->whereKey($data['label']));
        }

        if ($request->boolean('starred')) {
            $query->where('starred', true);
        }

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $perPage = (int) ($data['per_page'] ?? config('inbox.http.per_page', 25));
        $page = $query->cursorPaginate($perPage);

        return $this->respond(EntryResource::collection($page->items()), [
            'per_page' => $page->perPage(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'prev_cursor' => $page->previousCursor()?->encode(),
        ]);
    }

    public function unreadCounts(Request $request): JsonResponse
    {
        return $this->respond($this->inbox->unreadCounts($this->inboxUser($request)));
    }
}
