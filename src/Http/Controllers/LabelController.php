<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kurt\Modules\Core\Http\Controllers\ApiController;
use Kurt\Modules\Inbox\Http\Concerns\InteractsWithInboxUser;
use Kurt\Modules\Inbox\Http\Requests\LabelRequest;
use Kurt\Modules\Inbox\Http\Resources\LabelResource;
use Kurt\Modules\Inbox\Models\Label;
use Kurt\Modules\Inbox\Support\InboxManager;

final class LabelController extends ApiController
{
    use InteractsWithInboxUser;

    public function __construct(private readonly InboxManager $inbox) {}

    public function index(Request $request): JsonResponse
    {
        $labels = Label::query()
            ->where('user_id', $this->inboxUser($request)->getKey())
            ->orderBy('name')
            ->get();

        return $this->respond(LabelResource::collection($labels));
    }

    public function store(LabelRequest $request): JsonResponse
    {
        $label = $this->inbox->createLabel(
            $this->inboxUser($request),
            (string) $request->string('name'),
            $request->filled('color') ? (string) $request->string('color') : null,
        );

        return $this->respondCreated(LabelResource::make($label));
    }

    public function destroy(Label $label): JsonResponse
    {
        $this->authorizeOrNotFound('delete', $label);
        $this->inbox->deleteLabel($label);

        return $this->respondNoContent();
    }
}
