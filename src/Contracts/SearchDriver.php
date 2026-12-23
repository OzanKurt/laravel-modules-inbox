<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Kurt\Modules\Inbox\Models\Entry;

interface SearchDriver
{
    /**
     * Narrow a query over one user's entries to those matching the term.
     *
     * @param  Builder<Entry>  $entries
     * @return Builder<Entry>
     */
    public function apply(Builder $entries, string $term, int|string $viewerId): Builder;
}
