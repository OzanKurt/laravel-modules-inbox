<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Requests;

class ForwardRequest extends ComposeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(self::addresseeRules(), [
            'body' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('inbox.body.max_length', 100_000)],
            'subject' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('inbox.subject_max_length', 255)],
        ], self::commonRules());
    }
}
