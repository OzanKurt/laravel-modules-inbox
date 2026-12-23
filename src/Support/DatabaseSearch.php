<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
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
        // `ESCAPE '!'` works the same on SQLite, MySQL and Postgres.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $userIds = $this->matchingUserIds($like);

        return $entries->whereHas('message', function (Builder $message) use ($like, $userIds, $viewerId): void {
            $message->where(function (Builder $q) use ($like, $userIds, $viewerId): void {
                $q->whereRaw("subject like ? escape '!'", [$like])
                    ->orWhereRaw("body like ? escape '!'", [$like]);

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
            (array) config('inbox.search.user_columns', ['name']),
            'is_string',
        ));

        if ($columns === []) {
            return [];
        }

        /** @var list<int|string> */
        return $this->users->newQuery()
            ->where(function (Builder $q) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $q->whereRaw($this->escapedLike($column), [$like], 'or');
                }
            })
            ->limit(500)
            ->pluck($this->users->primaryKey())
            ->all();
    }

    /** `<column> like ? escape '!'` with the configured column wrapped by the grammar. */
    private function escapedLike(string $column): Expression
    {
        return new class($column) implements Expression
        {
            public function __construct(private readonly string $column) {}

            public function getValue(Grammar $grammar): string
            {
                $column = $grammar->wrap($this->column);

                // Laravel casts LIKE columns to text on Postgres, so json or numeric columns work.
                return ($grammar instanceof PostgresGrammar ? "({$column})::text" : $column)." like ? escape '!'";
            }
        };
    }
}
