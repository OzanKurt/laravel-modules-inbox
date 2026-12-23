<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Database\Eloquent\Builder;
use Kurt\Modules\Inbox\Contracts\SearchDriver;
use RuntimeException;

/**
 * Laravel Scout search. Set `inbox.search.scout_model` to a subclass of the
 * Message model that uses Laravel\Scout\Searchable; the matching message keys
 * then narrow the user's entries, so ownership and bcc rules still apply.
 * Keep recipients out of the index: a match on a bcc recipient's name would
 * apply to every holder of the message.
 */
final class ScoutSearch implements SearchDriver
{
    public function apply(Builder $entries, string $term, int|string $viewerId): Builder
    {
        $model = config('inbox.search.scout_model');

        if (! is_string($model) || ! class_exists($model) || ! method_exists($model, 'search')) {
            throw new RuntimeException('Set inbox.search.scout_model to a searchable Message subclass to use Scout search.');
        }

        /** @var iterable<int|string> $keys */
        // shortcut: matches past the first 1000 are dropped; page through Scout if mailboxes outgrow it.
        $keys = $model::search($term)->take(1000)->keys();

        return $entries->whereIn('message_id', collect($keys)->all());
    }
}
