<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Kurt\Modules\Core\Contracts\ModuleCache;
use Kurt\Modules\Core\Support\ModuleCacheFactory;
use Kurt\Modules\Inbox\Enums\EntryRole;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Models\Entry;

/**
 * Unread counts per folder for one user, cached per the module cache config
 * and forgotten by the entry and message observers on every relevant change.
 */
final class UnreadCounts
{
    private ModuleCache $cache;

    public function __construct(ModuleCacheFactory $factory)
    {
        $this->cache = $factory->for('inbox');
    }

    /**
     * @return array<string, int>
     */
    public function for(int|string $userId): array
    {
        /** @var array<string, int> */
        return $this->cache->remember($this->key($userId), fn (): array => $this->compute($userId));
    }

    public function forget(int|string $userId): void
    {
        $this->cache->forget($this->key($userId));
    }

    /**
     * @return array<string, int>
     */
    private function compute(int|string $userId): array
    {
        $counts = array_fill_keys(array_map(fn (Folder $f): string => $f->value, Folder::cases()), 0);

        $rows = Entry::query()
            ->ownedBy($userId)
            ->visible()
            ->where('role', EntryRole::Recipient->value)
            ->whereNull('read_at')
            ->toBase()
            ->select('folder')
            ->selectRaw('count(*) as aggregate')
            ->groupBy('folder')
            ->pluck('aggregate', 'folder');

        foreach ($rows as $folder => $count) {
            $counts[(string) $folder] = (int) $count;
        }

        $counts[Folder::Trash->value] = Entry::query()
            ->inFolder(Folder::Trash)
            ->ownedBy($userId)
            ->visible()
            ->where('role', EntryRole::Recipient->value)
            ->whereNull('read_at')
            ->count();

        return $counts;
    }

    private function key(int|string $userId): string
    {
        return 'unread:'.$userId;
    }
}
