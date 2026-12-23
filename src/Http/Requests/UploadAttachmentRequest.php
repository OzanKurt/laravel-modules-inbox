<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.(int) config('inbox.attachments.max_size_kb', 5_120)],
        ];
    }
}
