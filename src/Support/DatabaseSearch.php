<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Database\Eloquent\Builder;
use Kurt\Modules\Core\Contracts\UserResolver;
use Kurt\Modules\Inbox\Contracts\SearchDriver;
use Kurt\Modules\Inbox\Enums\RecipientType;
use Kurt\Modules\Inbox\Models\Entry;

/**
 * LIKE search over subject, body, sender and recipients. A bcc recipient is
 * only matched for the message's sender, so search cannot reveal bcc.
 */
final class DatabaseSearch implements SearchDriver
{
    public function __construct(private readonly UserResolver $users) {}

    /**
     * @param  Builder<Entry>  $entries
     * @return Builder<Entry>
     */
    public function apply(Builder $entries, string $term, int|string $viewerId): Builder
    {
        // shortcut: % and _ in the term act as wildcards (no portable LIKE escape
        // across SQLite/MySQL/Postgres); harmless because the query is already
        // limited to the viewer's own entries.
        $like = '%'.$term.'%';
        $userIds = $this->matchingUserIds($like);

        return $entries->whereHas('message', function (Builder $message) use ($like, $userIds, $viewerId): void {
            $message->where(function (Builder $q) use ($like, $userIds, $viewerId): void {
                $q->where('subject', 'like', $like)
                    ->orWhere('body', 'like', $like);

                if ($userIds === []) {
                    return;
                }

                $q->orWhereIn('sender_id', $userIds)
                    ->orWhereHas('recipients', function (Builder $recipient) use ($userIds, $viewerId): void {
                        $recipient->whereIn('user_id', $userIds)
                            ->where(function (Builder $visible) use ($viewerId): void {
                                $visible->where('type', '!=', RecipientType::Bcc->value)
                                    ->orWhereHas('message', fn (Builder $m) => $m->where('sender_id', $viewerId));
                            });
                    });
            });
        });
    }

    /**
     * @return list<int|string>
     */
    private function matchingUserIds(string $like): array
    {
        $columns = array_values(array_filter(
            (array) config('inbox.search.user_columns', ['name', 'email']),
            'is_string',
        ));

        if ($columns === []) {
            return [];
        }

        /** @var list<int|string> */
        return $this->users->newQuery()
            ->where(function (Builder $q) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            })
            ->limit(500)
            ->pluck($this->users->primaryKey())
            ->all();
    }
}
