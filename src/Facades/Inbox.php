<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Facades;

use Illuminate\Support\Facades\Facade;
use Kurt\Modules\Inbox\Support\InboxManager;

/**
 * @method static \Kurt\Modules\Inbox\Models\Message send(\Illuminate\Database\Eloquent\Model $from, \Kurt\Modules\Inbox\Support\Composition|array<string, mixed> $data)
 * @method static \Kurt\Modules\Inbox\Models\Draft saveDraft(\Illuminate\Database\Eloquent\Model $author, \Kurt\Modules\Inbox\Support\Composition|array<string, mixed> $data, ?\Kurt\Modules\Inbox\Models\Draft $draft = null)
 * @method static \Kurt\Modules\Inbox\Models\Message sendDraft(\Illuminate\Database\Eloquent\Model $author, \Kurt\Modules\Inbox\Models\Draft $draft)
 * @method static void discardDraft(\Illuminate\Database\Eloquent\Model $author, \Kurt\Modules\Inbox\Models\Draft $draft)
 * @method static \Kurt\Modules\Inbox\Models\Message reply(\Illuminate\Database\Eloquent\Model $user, \Kurt\Modules\Inbox\Models\Message|\Kurt\Modules\Inbox\Models\Entry $target, \Kurt\Modules\Inbox\Support\Composition|array<string, mixed> $data, bool $all = false)
 * @method static \Kurt\Modules\Inbox\Models\Message forward(\Illuminate\Database\Eloquent\Model $user, \Kurt\Modules\Inbox\Models\Message|\Kurt\Modules\Inbox\Models\Entry $target, \Kurt\Modules\Inbox\Support\Composition|array<string, mixed> $data)
 * @method static \Kurt\Modules\Inbox\Models\Entry move(\Kurt\Modules\Inbox\Models\Entry $entry, \Kurt\Modules\Inbox\Enums\Folder $folder)
 * @method static \Kurt\Modules\Inbox\Models\Entry markRead(\Kurt\Modules\Inbox\Models\Entry $entry, bool $read = true)
 * @method static \Kurt\Modules\Inbox\Models\Entry star(\Kurt\Modules\Inbox\Models\Entry $entry, bool $starred = true)
 * @method static \Kurt\Modules\Inbox\Models\Entry trash(\Kurt\Modules\Inbox\Models\Entry $entry)
 * @method static \Kurt\Modules\Inbox\Models\Entry restore(\Kurt\Modules\Inbox\Models\Entry $entry)
 * @method static void purge(\Kurt\Modules\Inbox\Models\Entry $entry)
 * @method static \Kurt\Modules\Inbox\Models\Block markJunk(\Illuminate\Database\Eloquent\Model $user, \Illuminate\Database\Eloquent\Model|int|string $sender)
 * @method static \Kurt\Modules\Inbox\Models\Block block(\Illuminate\Database\Eloquent\Model $user, \Illuminate\Database\Eloquent\Model|int|string $target)
 * @method static void unblock(\Illuminate\Database\Eloquent\Model $user, \Illuminate\Database\Eloquent\Model|int|string $target)
 * @method static \Illuminate\Database\Eloquent\Builder<\Kurt\Modules\Inbox\Models\Entry> search(\Illuminate\Database\Eloquent\Model $user, string $term, ?\Kurt\Modules\Inbox\Enums\Folder $folder = null)
 * @method static \Illuminate\Database\Eloquent\Builder<\Kurt\Modules\Inbox\Models\Entry> folder(\Illuminate\Database\Eloquent\Model $user, \Kurt\Modules\Inbox\Enums\Folder $folder)
 * @method static array<string, int> unreadCounts(\Illuminate\Database\Eloquent\Model $user)
 *
 * @see InboxManager
 */
final class Inbox extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return InboxManager::class;
    }
}
