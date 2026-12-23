<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * File metadata. The download URL is the authorised route, never a disk URL.
 *
 * @mixin Media
 */
class AttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Media $media */
        $media = $this->resource;

        return [
            'id' => $media->id,
            'name' => $media->name,
            'mime_type' => $media->mime_type,
            'size' => $media->size,
            'download_url' => Route::has('inbox.api.attachments.show')
                ? route('inbox.api.attachments.show', ['media' => $media->id])
                : null,
        ];
    }
}
