<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Support\Participants;

/**
 * @mixin Block
 */
class BlockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Block $block */
        $block = $this->resource;

        return [
            'user' => Participants::present($block->blockedUser),
            'type' => $block->type->value,
            'created_at' => $block->created_at->toIso8601String(),
        ];
    }
}
