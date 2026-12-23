<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Http\Requests;

/** Draft autosave: every field is optional. */
class DraftRequest extends ComposeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(self::addresseeRules(), [
            'subject' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('inbox.subject_max_length', 255)],
            'body' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('inbox.body.max_length', 100_000)],
        ], self::commonRules());
    }
}
