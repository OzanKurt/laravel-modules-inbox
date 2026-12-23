<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Enums\BlockType;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Requests\BlockRequest;
use Kurt\Modules\Inbox\Http\Resources\BlockResource;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Support\InboxManager;

final class BlockController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(private readonly InboxManager $inbox) {}

    public function index(Request $request): JsonResponse
    {
        $blocks = Block::query()
            ->where('user_id', $this->inboxUser($request)->getKey())
            ->with('blockedUser')
            ->orderByDesc('id')
            ->get();

        return $this->respond(BlockResource::collection($blocks));
    }

    public function store(BlockRequest $request): JsonResponse
    {
        $user = $this->inboxUser($request);
        $target = (int) $request->integer('user_id');

        $block = BlockType::from((string) $request->string('type')) === BlockType::Junk
            ? $this->inbox->markJunk($user, $target)
            : $this->inbox->block($user, $target);

        return $this->respondCreated(BlockResource::make($block->load('blockedUser')));
    }

    public function destroy(Request $request, int $user): JsonResponse
    {
        $this->inbox->unblock($this->inboxUser($request), $user);

        return $this->respondNoContent();
    }
}
