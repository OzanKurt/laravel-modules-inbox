<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Kurt\Modules\Core\Concerns\ResolvesUser;
use Kurt\Modules\Inbox\Enums\EntryRole;
use Kurt\Modules\Inbox\Enums\Folder;

/**
 * A participant's own copy of a message: folder, read state, star, labels and
 * trash. `deleted_at` marks the trash (the folder is kept for restore);
 * `purged_at` marks a copy the participant deleted for good.
 *
 * @property int $id
 * @property int $message_id
 * @property int $conversation_id
 * @property int $user_id
 * @property EntryRole $role
 * @property Folder $folder
 * @property Carbon|null $read_at
 * @property bool $starred
 * @property Carbon|null $purged_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property Message $message
 * @property Conversation $conversation
 * @property Model|null $user
 * @property Collection<int, Label> $labels
 */
class Entry extends Model
{
    use ResolvesUser;
    use SoftDeletes;

    protected $table = 'inbox_entries';

    /**
     * Nothing is mass assignable: every column is owned by the Inbox service.
     *
     * @var list<string>
     */
    protected $fillable = [];

    /** @var array<string, string> */
    protected $casts = [
        'role' => EntryRole::class,
        'folder' => Folder::class,
        'read_at' => 'datetime',
        'starred' => 'boolean',
        'purged_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->userBelongsTo('user_id');
    }

    /**
     * @return BelongsToMany<Label, $this>
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'inbox_entry_label', 'entry_id', 'label_id')->withTimestamps();
    }

    public function isTrashed(): bool
    {
        return $this->deleted_at !== null;
    }

    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    /** The folder the entry shows in, trash included. */
    public function currentFolder(): Folder
    {
        return $this->isTrashed() ? Folder::Trash : $this->folder;
    }

    /**
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    public function scopeOwnedBy(Builder $query, int|string $userId): Builder
    {
        return $query->where($query->qualifyColumn('user_id'), $userId);
    }

    /**
     * Entries whose message is sent, not hidden by moderation and not deleted.
     *
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereHas('message', function (Builder $message): void {
            $message->whereNull('hidden_at');
        });
    }

    /**
     * Entries in a folder. Trash lists trashed, not purged entries; the other
     * folders list entries that are not trashed.
     *
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    public function scopeInFolder(Builder $query, Folder $folder): Builder
    {
        if ($folder === Folder::Trash) {
            /** @var Builder<Entry> $trashed */
            $trashed = $query->onlyTrashed();

            return $trashed->whereNull($query->qualifyColumn('purged_at'));
        }

        return $query->where($query->qualifyColumn('folder'), $folder->value);
    }
}
