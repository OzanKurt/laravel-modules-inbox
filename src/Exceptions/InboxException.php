<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Base class for inbox domain errors. Each carries an HTTP status, and Laravel
 * renders it as the Core error envelope when it escapes a request.
 */
abstract class InboxException extends RuntimeException
{
    abstract public function status(): int;

    protected static function translate(string $key): string
    {
        $line = __('inbox::inbox.errors.'.$key);

        return is_string($line) ? $line : $key;
    }

    /**
     * @return array<string, mixed>
     */
    public function errors(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [];
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(
            ['message' => $this->getMessage(), 'errors' => (object) $this->errors()],
            $this->status(),
            $this->headers(),
        );
    }
}
