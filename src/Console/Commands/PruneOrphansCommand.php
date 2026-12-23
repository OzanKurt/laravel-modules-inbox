<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Console\Commands;

use Illuminate\Console\Command;
use Kurt\Modules\Inbox\Support\InboxManager;

/**
 * Deletes messages that no user holds any more and drafts whose author was
 * deleted, files included. Catches user deletes that fired no model events.
 */
final class PruneOrphansCommand extends Command
{
    protected $signature = 'inbox:prune-orphans';

    protected $description = 'Delete inbox messages and drafts that no remaining user holds, with their attachments.';

    public function handle(InboxManager $inbox): int
    {
        $pruned = $inbox->pruneOrphans();

        $this->info("Pruned {$pruned} orphaned inbox messages.");

        return self::SUCCESS;
    }
}
