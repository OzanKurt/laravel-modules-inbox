<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a new message. Authorization happens in the Inbox service (who may
 * write to whom) and the controller; only shape is checked here.
 */
class ComposeRequest extends FormRequest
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
        return array_merge(self::addresseeRules(), [
            'subject' => ['required', 'string', 'max:'.(int) config('inbox.subject_max_length', 255)],
            'body' => ['required', 'string', 'max:'.(int) config('inbox.body.max_length', 100_000)],
        ], self::commonRules());
    }

    /**
     * @return array<string, mixed>
     */
    public static function addresseeRules(): array
    {
        $max = (int) config('inbox.sending.max_recipients', 50);

        return [
            'to' => ['sometimes', 'array', 'max:'.$max],
            'to.*' => ['integer', 'distinct'],
            'cc' => ['sometimes', 'array', 'max:'.$max],
            'cc.*' => ['integer', 'distinct'],
            'bcc' => ['sometimes', 'array', 'max:'.$max],
            'bcc.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function commonRules(): array
    {
        return [
            'format' => ['sometimes', 'string', Rule::in((array) config('inbox.body.allowed_formats', ['html', 'markdown']))],
            'client_token' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'attachments' => ['sometimes', 'array', 'max:'.(int) config('inbox.attachments.max_count', 5)],
            'attachments.*' => ['file', 'max:'.(int) config('inbox.attachments.max_size_kb', 5_120)],
        ];
    }

    /**
     * Only the validated keys, never the raw input.
     *
     * @return array<string, mixed>
     */
    public function composition(): array
    {
        /** @var array<string, mixed> */
        return $this->safe()->only(['to', 'cc', 'bcc', 'subject', 'body', 'format', 'client_token', 'attachments']);
    }
}
