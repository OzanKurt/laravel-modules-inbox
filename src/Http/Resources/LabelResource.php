<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Kurt\Modules\Inbox\Models\Label;

/**
 * @mixin Label
 */
class LabelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Label $label */
        $label = $this->resource;

        return ['id' => $label->id, 'name' => $label->name, 'color' => $label->color];
    }
}
