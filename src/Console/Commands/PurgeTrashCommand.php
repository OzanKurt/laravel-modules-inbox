<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Console\Commands;

use Illuminate\Console\Command;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Support\InboxManager;

/**
 * Purges entries that sat in the trash longer than the retention period. Each
 * message row is deleted once its last holder purged it.
 */
final class PurgeTrashCommand extends Command
{
    protected $signature = 'inbox:purge-trash {--days= : Retention in days (defaults to inbox.trash.retention_days)}';

    protected $description = 'Purge inbox entries that have been in the trash longer than the retention period.';

    public function handle(InboxManager $inbox): int
    {
        $option = $this->option('days');
        $days = is_numeric($option) ? (int) $option : (int) config('inbox.trash.retention_days', 30);

        if ($days < 0) {
            $this->error('Retention must be zero or more days.');

            return self::FAILURE;
        }

        $purged = 0;

        Entry::onlyTrashed()
            ->whereNull('purged_at')
            ->where('deleted_at', '<=', now()->subDays($days))
            ->chunkById(200, function ($entries) use ($inbox, &$purged): void {
                foreach ($entries as $entry) {
                    $inbox->purge($entry);
                    $purged++;
                }
            });

        $this->info("Purged {$purged} trashed inbox entries.");

        return self::SUCCESS;
    }
}
