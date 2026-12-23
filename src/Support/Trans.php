<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

/** Typed access to the module's translation lines. */
final class Trans
{
    /**
     * @param  array<string, string>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $line = __('inbox::inbox.'.$key, $replace);

        return is_string($line) ? $line : $key;
    }
}
