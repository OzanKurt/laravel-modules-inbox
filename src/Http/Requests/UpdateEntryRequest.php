<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Kurt\Modules\Inbox\Enums\Folder;

class UpdateEntryRequest extends FormRequest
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
            'folder' => ['sometimes', 'string', Rule::enum(Folder::class)],
            'read' => ['sometimes', 'boolean'],
            'starred' => ['sometimes', 'boolean'],
            'labels' => ['sometimes', 'array'],
            'labels.*' => ['integer', 'distinct'],
        ];
    }
}
