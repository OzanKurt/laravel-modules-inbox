<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kurt\Modules\Core\Contracts\UserResolver;
use Kurt\Modules\Inbox\Contracts\MessagingPolicy;
use Kurt\Modules\Inbox\Contracts\SearchDriver;
use Kurt\Modules\Inbox\Enums\BlockType;
use Kurt\Modules\Inbox\Enums\BodyFormat;
use Kurt\Modules\Inbox\Enums\EntryRole;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Enums\RecipientType;
use Kurt\Modules\Inbox\Events\AttachmentAdded;
use Kurt\Modules\Inbox\Events\AttachmentRemoved;
use Kurt\Modules\Inbox\Events\BlockRemoved;
use Kurt\Modules\Inbox\Events\DraftDiscarded;
use Kurt\Modules\Inbox\Events\DraftSaved;
use Kurt\Modules\Inbox\Events\EntryLabelsChanged;
use Kurt\Modules\Inbox\Events\EntryMarkedRead;
use Kurt\Modules\Inbox\Events\EntryMarkedUnread;
use Kurt\Modules\Inbox\Events\EntryMoved;
use Kurt\Modules\Inbox\Events\EntryPurged;
use Kurt\Modules\Inbox\Events\EntryRestored;
use Kurt\Modules\Inbox\Events\EntryStarred;
use Kurt\Modules\Inbox\Events\EntryTrashed;
use Kurt\Modules\Inbox\Events\EntryUnstarred;
use Kurt\Modules\Inbox\Events\LabelCreated;
use Kurt\Modules\Inbox\Events\LabelDeleted;
use Kurt\Modules\Inbox\Events\MessageDeleted;
use Kurt\Modules\Inbox\Events\MessageHidden;
use Kurt\Modules\Inbox\Events\MessageSent;
use Kurt\Modules\Inbox\Events\MessageUnhidden;
use Kurt\Modules\Inbox\Events\NewInboxMessage;
use Kurt\Modules\Inbox\Events\UserBlocked;
use Kurt\Modules\Inbox\Events\UserMarkedJunk;
use Kurt\Modules\Inbox\Exceptions\ContentRejected;
use Kurt\Modules\Inbox\Exceptions\InvalidMove;
use Kurt\Modules\Inbox\Exceptions\InvalidRecipients;
use Kurt\Modules\Inbox\Exceptions\NoRecipients;
use Kurt\Modules\Inbox\Exceptions\NotAParticipant;
use Kurt\Modules\Inbox\Exceptions\RecipientNotAllowed;
use Kurt\Modules\Inbox\Exceptions\TooManyMessages;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Models\Conversation;
use Kurt\Modules\Inbox\Models\Draft;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Label;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Models\Recipient;
use Kurt\Modules\Inbox\Notifications\NewInboxMessageNotification;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * The headless inbox API. Every state change goes through here, dispatches its
 * domain event, and enforces the module's limits, so the HTTP API and any
 * other caller behave the same.
 */
final class InboxManager
{
    public function __construct(
        private readonly UserResolver $users,
        private readonly BodyRenderer $renderer,
        private readonly AttachmentStore $attachments,
        private readonly UnreadCounts $unread,
        private readonly RateLimiter $limiter,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Composing and sending
    |--------------------------------------------------------------------------
    */

    /**
     * Send a new message. With a client token, repeating the call returns the
     * message from the first call instead of sending it twice.
     *
     * @param  Composition|array<string, mixed>  $data
     */
    public function send(Model $from, Composition|array $data): Message
    {
        $composition = Composition::from($data);

        if ($composition->clientToken !== null) {
            $existing = $this->findByToken($from, $composition->clientToken);

            if ($existing !== null && ! $existing->isDraft()) {
                return $existing;
            }

            if ($existing !== null) {
                $draft = $this->saveDraft($from, $composition, $this->asDraft($existing));

                return $this->sendDraft($from, $draft);
            }
        }

        $this->hitRateLimit($from);

        try {
            $draft = $this->persistDraft($from, $composition);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent call with the same client token won the insert.
            $winner = $composition->clientToken !== null ? $this->findByToken($from, $composition->clientToken) : null;

            if ($winner === null) {
                throw $e;
            }

            return $winner->isDraft() ? $this->deliver($from, $this->asDraft($winner)) : $winner;
        }

        return $this->deliverFresh($from, $draft);
    }

    /**
     * Create or update a draft. Drafts belong to their author only and stay
     * editable until sent.
     *
     * @param  Composition|array<string, mixed>  $data
     */
    public function saveDraft(Model $author, Composition|array $data, ?Draft $draft = null): Draft
    {
        $composition = Composition::from($data);

        if ($draft !== null) {
            $this->assertDraftOwner($author, $draft);
        }

        return $this->persistDraft($author, $composition, $draft);
    }

    /** Send a draft. Sending an already sent draft returns the sent message. */
    public function sendDraft(Model $author, Draft $draft): Message
    {
        $alreadySent = Message::query()
            ->whereKey($draft->getKey())
            ->where('sender_id', $this->key($author))
            ->whereNotNull('sent_at')
            ->first();

        if ($alreadySent !== null) {
            return $alreadySent;
        }

        $this->assertDraftOwner($author, $draft);
        $this->hitRateLimit($author);

        return $this->deliver($author, $draft);
    }

    public function discardDraft(Model $author, Draft $draft): void
    {
        $this->assertDraftOwner($author, $draft);

        $this->dropDraft($draft, $this->key($author));
    }

    /**
     * Removes what a user leaves behind: their drafts with files, and every
     * message nobody else still holds. Copies other users hold stay; a sent
     * message keeps a null sender. Runs on user deletion; call it yourself
     * when users are deleted without model events.
     */
    /**
     * Ids of the messages a user holds an entry for, plus their drafts: what a
     * prune after their deletion has to look at. Read-only.
     *
     * @return list<int|string>
     */
    public function messageIdsOf(Model|int|string $user): array
    {
        $id = $user instanceof Model ? $user->getKey() : $user;

        /** @var list<int|string> */
        return Entry::withTrashed()->where('user_id', $id)->distinct()->pluck('message_id')
            ->merge(Message::withTrashed()->whereNull('sent_at')->where('sender_id', $id)->pluck('id'))
            ->unique()->values()->all();
    }

    public function forgetUser(Model|int|string $user): void
    {
        $id = $user instanceof Model ? $user->getKey() : $user;

        Message::withTrashed()->whereNull('sent_at')->where('sender_id', $id)
            ->eachById(fn (Message $draft) => $this->dropDraft($draft, $id));

        Entry::withTrashed()->where('user_id', $id)->whereNull('purged_at')
            ->eachById(fn (Entry $entry) => $this->purge($entry));
    }

    /**
     * Deletes messages no user holds any more and drafts whose author is gone,
     * files included. Catches deletes that bypassed forgetUser. Pass message
     * ids to check only those instead of the whole table.
     *
     * @param  list<int|string>|null  $only
     */
    public function pruneOrphans(?array $only = null): int
    {
        if ($only === []) {
            return 0;
        }

        $ids = Message::withTrashed()
            ->when($only !== null, fn (Builder $query) => $query->whereKey($only))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $sent) => $sent->whereNotNull('sent_at')
                    ->whereDoesntHave('entries', fn (Builder $entries) => $entries->withTrashed()->whereNull('purged_at')))
                ->orWhere(fn (Builder $draft) => $draft->whereNull('sent_at')->whereNull('sender_id')))
            ->pluck('id');

        foreach ($ids as $id) {
            $this->deleteMessage((int) $id);
        }

        return $ids->count();
    }

    /**
     * Reply to a message the user holds. The reply goes to the sender (or, for
     * the user's own message, to its original addressees); `$all` adds the
     * other to and cc recipients. Bcc recipients are never included.
     *
     * @param  Composition|array<string, mixed>  $data
     */
    public function reply(Model $user, Message|Entry $target, Composition|array $data, bool $all = false): Message
    {
        $message = $target instanceof Entry ? $target->message : $target;
        $this->assertParticipant($user, $message);

        $composition = Composition::from($data);

        if ($composition->clientToken !== null && ($existing = $this->findByToken($user, $composition->clientToken)) !== null) {
            return $existing->isDraft() ? throw ContentRejected::make('The client token belongs to a draft.') : $existing;
        }

        $me = (string) $this->key($user);
        $recipients = $message->recipients()->get();
        $visible = $recipients->filter(fn (Recipient $r): bool => $r->type !== RecipientType::Bcc);

        if ((string) $message->sender_id === $me) {
            $to = $visible->where('type', RecipientType::To)->pluck('user_id')->all();
            $cc = $all ? $visible->where('type', RecipientType::Cc)->pluck('user_id')->all() : [];
        } else {
            // A bcc recipient replying all writes to the sender only, or the others would learn of the bcc.
            $isBcc = $recipients->contains(fn (Recipient $r): bool => (string) $r->user_id === $me && $r->type === RecipientType::Bcc);
            $to = $message->sender_id !== null ? [$message->sender_id] : [];
            $cc = $all && ! $isBcc
                ? $visible->pluck('user_id')->reject(fn ($id): bool => (string) $id === $me)->all()
                : [];
        }

        $composition = new Composition(
            to: array_values($to),
            cc: array_values($cc),
            subject: $composition->subject !== '' ? $composition->subject : $this->prefixed('Re:', $message->subject),
            body: $composition->body,
            format: $composition->format,
            clientToken: $composition->clientToken,
            attachments: $composition->attachments,
        );

        $this->hitRateLimit($user);

        return $this->deliverFresh($user, $this->persistDraft($user, $composition, parent: $message));
    }

    /**
     * Forward a message the user holds to new addressees. The original body is
     * quoted below the new text and its attachments are copied.
     *
     * @param  Composition|array<string, mixed>  $data
     */
    public function forward(Model $user, Message|Entry $target, Composition|array $data): Message
    {
        $message = $target instanceof Entry ? $target->message : $target;
        $this->assertParticipant($user, $message);

        $composition = Composition::from($data);

        if ($composition->clientToken !== null && ($existing = $this->findByToken($user, $composition->clientToken)) !== null) {
            return $existing->isDraft() ? throw ContentRejected::make('The client token belongs to a draft.') : $existing;
        }

        $format = $composition->format ?? $this->defaultFormat();
        $intro = $this->renderer->render($composition->body, $format)['html'];

        $composition = new Composition(
            to: $composition->to,
            cc: $composition->cc,
            bcc: $composition->bcc,
            subject: $composition->subject !== '' ? $composition->subject : $this->prefixed('Fwd:', $message->subject),
            body: $intro.'<blockquote>'.$message->body.'</blockquote>',
            format: BodyFormat::Html,
            clientToken: $composition->clientToken,
            attachments: $composition->attachments,
        );

        $this->hitRateLimit($user);

        $draft = $this->persistDraft($user, $composition, forwardOf: $message);

        return $this->deliverFresh($user, $draft, function () use ($message, $draft, $user): void {
            foreach ($message->getMedia(Message::attachmentCollection()) as $media) {
                $this->attachments->copy($media, $draft, $user);
            }
        });
    }

    public function attach(Model $author, Draft $draft, UploadedFile $file): Media
    {
        $this->assertDraftOwner($author, $draft);

        $media = $this->attachments->add($draft, $file, $author);
        $this->dispatch(new AttachmentAdded($draft, $media));

        return $media;
    }

    public function detach(Model $author, Draft $draft, Media $media): void
    {
        $this->assertDraftOwner($author, $draft);

        if ((string) $media->model_id !== (string) $draft->getKey()) {
            throw InvalidMove::make('The file does not belong to this draft.');
        }

        $id = (int) $media->getKey();
        $media->delete();
        $this->dispatch(new AttachmentRemoved($draft, $id));
    }

    /*
    |--------------------------------------------------------------------------
    | Mailbox state
    |--------------------------------------------------------------------------
    */

    public function move(Entry $entry, Folder $folder): Entry
    {
        if ($folder === Folder::Trash) {
            return $this->trash($entry);
        }

        $isSenderCopy = $entry->role === EntryRole::Sender;

        if ($entry->isPurged() || $entry->folder === Folder::Drafts
            || (! $folder->isMoveTarget() && ! ($folder === Folder::Sent && $isSenderCopy))) {
            throw InvalidMove::make();
        }

        $from = $entry->currentFolder();

        if ($entry->isTrashed()) {
            $entry->deleted_at = null;
        }

        $entry->folder = $folder;
        $entry->save();

        $this->dispatch(new EntryMoved($entry, $from, $folder));

        return $entry;
    }

    public function markRead(Entry $entry, bool $read = true): Entry
    {
        if ($read === ! $entry->isUnread()) {
            return $entry;
        }

        $entry->read_at = $read ? now() : null;
        $entry->save();

        $this->dispatch($read ? new EntryMarkedRead($entry) : new EntryMarkedUnread($entry));

        return $entry;
    }

    public function star(Entry $entry, bool $starred = true): Entry
    {
        if ($entry->starred === $starred) {
            return $entry;
        }

        $entry->starred = $starred;
        $entry->save();

        $this->dispatch($starred ? new EntryStarred($entry) : new EntryUnstarred($entry));

        return $entry;
    }

    /** Move an entry to the trash. Trashing a draft discards it. */
    public function trash(Entry $entry): Entry
    {
        if ($entry->folder === Folder::Drafts && $entry->message()->withTrashed()->value('sent_at') === null) {
            $draft = Draft::query()->findOrFail($entry->message_id);
            $owner = $this->users->newQuery()->findOrFail($entry->user_id);
            $this->discardDraft($owner, $draft);

            return $entry;
        }

        if ($entry->isTrashed()) {
            return $entry;
        }

        $entry->delete();
        $this->dispatch(new EntryTrashed($entry));

        return $entry;
    }

    public function restore(Entry $entry): Entry
    {
        if ($entry->isPurged()) {
            throw InvalidMove::make();
        }

        if (! $entry->isTrashed()) {
            return $entry;
        }

        $entry->restore();
        $this->dispatch(new EntryRestored($entry));

        return $entry;
    }

    /**
     * Delete the user's copy for good. The message row (and its files) goes
     * once no participant holds it any more.
     */
    public function purge(Entry $entry): void
    {
        if ($entry->isPurged()) {
            return;
        }

        $entry->purged_at = now();
        $entry->deleted_at ??= now();
        $entry->save();
        $entry->labels()->detach();

        $this->dispatch(new EntryPurged($entry));

        $this->collect($entry->message_id);
    }

    /**
     * @param  list<int|string>  $labelIds
     */
    public function syncLabels(Entry $entry, array $labelIds): Entry
    {
        $owned = Label::query()
            ->where('user_id', $entry->user_id)
            ->whereIn('id', $labelIds)
            ->pluck('id')
            ->all();

        if (count($owned) !== count(array_unique($labelIds))) {
            throw InvalidMove::make('Unknown label.');
        }

        $entry->labels()->sync($owned);
        $entry->unsetRelation('labels');
        $this->dispatch(new EntryLabelsChanged($entry));

        return $entry;
    }

    public function createLabel(Model $user, string $name, ?string $color = null): Label
    {
        $label = new Label(['name' => $name, 'color' => $color]);
        $label->user_id = (int) $this->key($user);
        $label->save();

        $this->dispatch(new LabelCreated($label));

        return $label;
    }

    public function deleteLabel(Label $label): void
    {
        $label->entries()->detach();
        $label->forceDelete();

        $this->dispatch(new LabelDeleted($label));
    }

    /*
    |--------------------------------------------------------------------------
    | Junk and blocks
    |--------------------------------------------------------------------------
    */

    public function markJunk(Model $user, Model|int|string $sender): Block
    {
        return $this->rule($user, $sender, BlockType::Junk);
    }

    public function block(Model $user, Model|int|string $target): Block
    {
        return $this->rule($user, $target, BlockType::Block);
    }

    /** Lift a junk or block rule. */
    public function unblock(Model $user, Model|int|string $target): void
    {
        $targetId = $target instanceof Model ? $target->getKey() : $target;

        $block = Block::query()
            ->where('user_id', $this->key($user))
            ->where('blocked_user_id', $targetId)
            ->first();

        if ($block !== null) {
            $this->removeBlock($block);
        }
    }

    public function removeBlock(Block $block): void
    {
        $block->delete();
        $this->dispatch(new BlockRemoved($block));
    }

    /*
    |--------------------------------------------------------------------------
    | Reading
    |--------------------------------------------------------------------------
    */

    /**
     * A user's entries in a folder, newest first.
     *
     * @return Builder<Entry>
     */
    public function folder(Model $user, Folder $folder): Builder
    {
        return Entry::query()
            ->inFolder($folder)
            ->ownedBy($this->key($user))
            ->visible()
            ->with(['message.sender', 'labels'])
            ->orderByDesc('id');
    }

    /**
     * Search a user's entries (all folders but the trash, unless one is given).
     *
     * @return Builder<Entry>
     */
    public function search(Model $user, string $term, ?Folder $folder = null): Builder
    {
        $query = $folder !== null
            ? $this->folder($user, $folder)
            : Entry::query()->ownedBy($this->key($user))->visible()->with(['message.sender', 'labels'])->orderByDesc('id');

        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        /** @var SearchDriver $driver */
        $driver = app(SearchDriver::class);

        return $driver->apply($query, $term, $this->key($user));
    }

    /**
     * The user's copies of the messages in a conversation, oldest first.
     *
     * @return Collection<int, Entry>
     */
    public function conversation(Model $user, Conversation $conversation): Collection
    {
        return Entry::query()
            ->ownedBy($this->key($user))
            ->where('conversation_id', $conversation->getKey())
            ->visible()
            ->whereHas('message', fn (Builder $m) => $m->whereNotNull('sent_at'))
            ->with(['message.sender', 'message.recipients', 'message.media', 'labels'])
            ->orderBy('message_id')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    public function unreadCounts(Model $user): array
    {
        return $this->unread->for($this->key($user));
    }

    /** Whether the user holds a copy of the message (not purged). */
    public function holds(Model|int|string $user, Message $message): bool
    {
        $userId = $user instanceof Model ? $user->getKey() : $user;

        return Entry::withTrashed()
            ->where('message_id', $message->getKey())
            ->where('user_id', $userId)
            ->whereNull('purged_at')
            ->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Moderation
    |--------------------------------------------------------------------------
    */

    public function hide(Message $message, bool $hidden = true): Message
    {
        if ($message->isHidden() === $hidden) {
            return $message;
        }

        $message->hidden_at = $hidden ? now() : null;
        $message->save();

        $this->dispatch($hidden ? new MessageHidden($message) : new MessageUnhidden($message));

        return $message;
    }

    /** Hard-delete a message for every participant, files included. */
    public function purgeMessage(Message $message): void
    {
        $this->deleteMessage((int) $message->getKey());
    }

    /*
    |--------------------------------------------------------------------------
    | Internals
    |--------------------------------------------------------------------------
    */

    private function persistDraft(Model $author, Composition $composition, ?Draft $draft = null, ?Message $parent = null, ?Message $forwardOf = null): Draft
    {
        $format = $composition->format ?? ($draft->body_format ?? $this->defaultFormat());
        $this->assertContent($composition, $format);
        $addressees = $this->resolveAddressees($author, $composition);
        $rendered = $this->renderer->render($composition->body, $format);
        $subject = trim($composition->subject);
        $authorId = $this->key($author);
        $isNew = $draft === null;

        $draft = DB::transaction(function () use ($draft, $parent, $forwardOf, $subject, $rendered, $format, $composition, $addressees, $authorId): Draft {
            if ($draft === null) {
                $conversation = $parent->conversation ?? Conversation::query()->create(['subject' => $subject]);

                $draft = new Draft;
                $draft->forceFill([
                    'conversation_id' => $conversation->getKey(),
                    'sender_id' => $authorId,
                    'parent_id' => $parent?->getKey(),
                    'forwarded_from_id' => $forwardOf?->getKey(),
                    'client_token' => $composition->clientToken,
                ]);
            } else {
                // Re-check under a row lock: a stale instance (a racing request)
                // must never rewrite a message that was sent meanwhile.
                if (! Draft::query()->whereKey($draft->getKey())->lockForUpdate()->exists()) {
                    throw NotAParticipant::make();
                }

                if ($draft->parent_id === null) {
                    $draft->conversation()->update(['subject' => $subject]);
                }
            }

            $draft->forceFill([
                'subject' => $subject,
                'body' => $rendered['html'],
                'body_source' => $rendered['source'],
                'body_format' => $format,
                'preview' => $rendered['preview'],
            ])->save();

            $this->ensureSenderEntry($draft, $authorId);
            $this->syncRecipients($draft, $addressees);

            return $draft;
        });

        // Files are written after the commit so no row lock waits on the disk.
        try {
            foreach ($composition->attachments as $file) {
                $this->attach($author, $draft, $file);
            }
        } catch (Throwable $e) {
            // A draft this call created goes with its files; an existing draft keeps what it had.
            if ($isNew) {
                $this->dropDraft($draft, $authorId);
            }

            throw $e;
        }

        $this->dispatch(new DraftSaved($draft));

        return $draft;
    }

    private function deliver(Model $from, Draft $draft): Message
    {
        $fromId = $this->key($from);
        $recipients = $draft->recipients()->get();

        if ($recipients->isEmpty()) {
            throw NoRecipients::make();
        }

        $this->assertMayMessage($from, $recipients);

        $rules = $this->rulesAgainst($fromId, $recipients->pluck('user_id')->values()->all());
        $sentAt = now();

        $entries = DB::transaction(function () use ($draft, $recipients, $rules, $sentAt, $fromId): ?array {
            // Conditional claim: only one concurrent call can flip sent_at.
            $claimed = Message::query()
                ->whereKey($draft->getKey())
                ->whereNull('sent_at')
                ->update(['sent_at' => $sentAt, 'updated_at' => $sentAt]);

            if ($claimed === 0) {
                return null;
            }

            $senderEntry = Entry::withTrashed()
                ->where('message_id', $draft->getKey())
                ->where('user_id', $fromId)
                ->where('role', EntryRole::Sender->value)
                ->first();

            if ($senderEntry !== null) {
                $senderEntry->folder = Folder::Sent;
                $senderEntry->deleted_at = null;
                $senderEntry->save();
            }

            Conversation::query()->whereKey($draft->conversation_id)->update(['last_message_at' => $sentAt]);

            $entries = [];

            foreach ($recipients as $recipient) {
                $rule = $rules[$recipient->user_id] ?? null;

                if ($rule === BlockType::Block) {
                    continue;
                }

                $entry = new Entry;
                $entry->forceFill([
                    'message_id' => $draft->getKey(),
                    'conversation_id' => $draft->conversation_id,
                    'user_id' => $recipient->user_id,
                    'role' => EntryRole::Recipient,
                    'folder' => $rule === BlockType::Junk ? Folder::Junk : Folder::Inbox,
                    'starred' => false,
                ])->save();

                $entries[] = $entry;
            }

            return $entries;
        });

        $message = Message::query()->whereKey($draft->getKey())->firstOrFail();

        if ($entries === null) {
            return $message;
        }

        $this->dispatch(new MessageSent($message));

        foreach ($entries as $entry) {
            $entry->setRelation('message', $message);
            $this->dispatch(new NewInboxMessage($entry));
            $this->notify($entry);
        }

        return $message;
    }

    /**
     * Delivers a draft this call just created. If delivery fails before the
     * message is sent, the draft goes too, so a refused send leaves nothing.
     *
     * @param  (callable(): void)|null  $prepare
     */
    private function deliverFresh(Model $from, Draft $draft, ?callable $prepare = null): Message
    {
        try {
            if ($prepare !== null) {
                $prepare();
            }

            return $this->deliver($from, $draft);
        } catch (Throwable $e) {
            if (Message::query()->whereKey($draft->getKey())->whereNull('sent_at')->exists()) {
                $this->dropDraft($draft, $this->key($from));
            }

            throw $e;
        }
    }

    private function notify(Entry $entry): void
    {
        if ($entry->folder === Folder::Junk || ! (bool) config('inbox.notifications.enabled', false)) {
            return;
        }

        $user = $this->users->newQuery()->find($entry->user_id);

        if ($user !== null && method_exists($user, 'notify')) {
            $user->notify(new NewInboxMessageNotification($entry));
        }
    }

    private function ensureSenderEntry(Message $draft, int|string $authorId): void
    {
        $exists = Entry::withTrashed()
            ->where('message_id', $draft->getKey())
            ->where('user_id', $authorId)
            ->where('role', EntryRole::Sender->value)
            ->exists();

        if ($exists) {
            return;
        }

        $entry = new Entry;
        $entry->forceFill([
            'message_id' => $draft->getKey(),
            'conversation_id' => $draft->conversation_id,
            'user_id' => $authorId,
            'role' => EntryRole::Sender,
            'folder' => Folder::Drafts,
            'read_at' => now(),
            'starred' => false,
        ])->save();
    }

    /**
     * @param  array<string, string>  $addressees  user id => type
     */
    private function syncRecipients(Message $draft, array $addressees): void
    {
        Recipient::withTrashed()->where('message_id', $draft->getKey())->forceDelete();

        foreach ($addressees as $userId => $type) {
            $recipient = new Recipient;
            $recipient->forceFill([
                'message_id' => $draft->getKey(),
                'user_id' => $userId,
                'type' => RecipientType::from($type),
            ])->save();
        }

        $draft->unsetRelation('recipients');
    }

    /**
     * Unknown users and users the author may not message fail the same way, so
     * a draft cannot be used to probe which ids exist or whom they belong to.
     *
     * @return array<string, string>
     */
    private function resolveAddressees(Model $author, Composition $composition): array
    {
        $addressees = $composition->addressees();

        if (count($addressees) > (int) config('inbox.sending.max_recipients', 50)) {
            throw InvalidRecipients::make('Too many recipients.');
        }

        if ($addressees === []) {
            return [];
        }

        /** @var MessagingPolicy $policy */
        $policy = app(MessagingPolicy::class);

        $allowed = $this->users->newQuery()
            ->whereIn($this->users->primaryKey(), array_keys($addressees))
            ->get()
            ->filter(fn (Model $user): bool => $policy->canMessage($author, $user))
            ->map(fn (Model $user): string => (string) $user->getKey())
            ->all();

        if (array_diff(array_map('strval', array_keys($addressees)), $allowed) !== []) {
            throw InvalidRecipients::make();
        }

        return $addressees;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Recipient>|Collection<int, Recipient>  $recipients
     */
    private function assertMayMessage(Model $from, iterable $recipients): void
    {
        /** @var MessagingPolicy $policy */
        $policy = app(MessagingPolicy::class);

        $ids = collect($recipients)->pluck('user_id')->all();
        $users = $this->users->newQuery()->whereIn($this->users->primaryKey(), $ids)->get();

        foreach ($users as $user) {
            if (! $policy->canMessage($from, $user)) {
                throw RecipientNotAllowed::make();
            }
        }
    }

    /**
     * Junk/block rules the recipients hold against the sender.
     *
     * @param  array<int, int>  $recipientIds
     * @return array<int, BlockType>
     */
    private function rulesAgainst(int|string $senderId, array $recipientIds): array
    {
        $junk = (bool) config('inbox.junk.enabled', true);
        $blocks = (bool) config('inbox.blocks.enabled', true);

        if (! $junk && ! $blocks) {
            return [];
        }

        $rules = [];

        $rows = Block::query()
            ->where('blocked_user_id', $senderId)
            ->whereIn('user_id', $recipientIds)
            ->get();

        foreach ($rows as $block) {
            if (($block->type === BlockType::Junk && $junk) || ($block->type === BlockType::Block && $blocks)) {
                $rules[$block->user_id] = $block->type;
            }
        }

        return $rules;
    }

    private function rule(Model $user, Model|int|string $target, BlockType $type): Block
    {
        $userId = $this->key($user);
        $targetId = $target instanceof Model ? $target->getKey() : $target;

        if ((string) $userId === (string) $targetId) {
            throw InvalidRecipients::make('A user cannot junk or block themselves.');
        }

        // Only users who can write to each other may be junked or blocked, so the
        // endpoint does not reveal users outside the caller's reach.
        $other = $this->users->newQuery()->whereKey($targetId)->first();
        /** @var MessagingPolicy $policy */
        $policy = app(MessagingPolicy::class);

        if ($other === null || (! $policy->canMessage($user, $other) && ! $policy->canMessage($other, $user))) {
            throw InvalidRecipients::make();
        }

        $block = Block::withTrashed()
            ->where('user_id', $userId)
            ->where('blocked_user_id', $targetId)
            ->first() ?? new Block;

        $block->forceFill([
            'user_id' => $userId,
            'blocked_user_id' => $targetId,
            'type' => $type,
            'deleted_at' => null,
        ])->save();

        $this->dispatch($type === BlockType::Junk ? new UserMarkedJunk($block) : new UserBlocked($block));

        return $block;
    }

    /** Hard-delete a message once nobody holds it. */
    private function collect(int $messageId): void
    {
        $held = Entry::withTrashed()
            ->where('message_id', $messageId)
            ->whereNull('purged_at')
            ->exists();

        if (! $held) {
            $this->deleteMessage($messageId);
        }
    }

    private function dropDraft(Message $draft, int|string $authorId): void
    {
        $id = (int) $draft->getKey();
        $conversationId = $draft->conversation_id;

        // Files first, outside any transaction; then the rows.
        $draft->clearMediaCollection(Message::attachmentCollection());

        DB::transaction(function () use ($id, $conversationId): void {
            Entry::withTrashed()->where('message_id', $id)->forceDelete();
            Recipient::withTrashed()->where('message_id', $id)->forceDelete();
            Message::withTrashed()->whereKey($id)->forceDelete();
            $this->dropEmptyConversation($conversationId);
        });

        $this->unread->forget($authorId);
        $this->dispatch(new DraftDiscarded($id, $authorId));
    }

    private function deleteMessage(int $messageId): void
    {
        $message = Message::withTrashed()->find($messageId);

        if ($message === null) {
            return;
        }

        $conversationId = $message->conversation_id;
        $userIds = Entry::withTrashed()->where('message_id', $messageId)->pluck('user_id')->unique()->all();

        // Files first, outside the transaction.
        $message->clearMediaCollection(Message::attachmentCollection());

        DB::transaction(function () use ($messageId, $conversationId): void {
            $entryIds = Entry::withTrashed()->where('message_id', $messageId)->pluck('id');
            DB::table('inbox_entry_label')->whereIn('entry_id', $entryIds)->delete();
            Entry::withTrashed()->where('message_id', $messageId)->forceDelete();
            Recipient::withTrashed()->where('message_id', $messageId)->forceDelete();
            Message::withTrashed()->where('parent_id', $messageId)->update(['parent_id' => null]);
            Message::withTrashed()->where('forwarded_from_id', $messageId)->update(['forwarded_from_id' => null]);
            Message::withTrashed()->whereKey($messageId)->forceDelete();
            $this->dropEmptyConversation($conversationId);
        });

        foreach ($userIds as $userId) {
            $this->unread->forget($userId);
        }

        $this->dispatch(new MessageDeleted($messageId, $conversationId));
    }

    private function dropEmptyConversation(int $conversationId): void
    {
        if (! Message::withTrashed()->where('conversation_id', $conversationId)->exists()) {
            Conversation::withTrashed()->whereKey($conversationId)->forceDelete();
        }
    }

    private function hitRateLimit(Model $user): void
    {
        $max = (int) config('inbox.sending.rate_limit.per_minute', 20);

        if ($max <= 0) {
            return;
        }

        $key = 'inbox-send:'.$this->key($user);

        // One atomic increment, so concurrent sends cannot all pass a stale check.
        if ($this->limiter->increment($key, 60) > $max) {
            throw TooManyMessages::retryAfter($this->limiter->availableIn($key));
        }
    }

    private function assertParticipant(Model $user, Message $message): void
    {
        if ($message->isDraft() || $message->isHidden() || ! $this->holds($user, $message)) {
            throw NotAParticipant::make();
        }
    }

    private function assertDraftOwner(Model $author, Message $draft): void
    {
        // Checked against the stored row, not the instance, which may be stale.
        $owned = Draft::query()
            ->whereKey($draft->getKey())
            ->where('sender_id', $this->key($author))
            ->exists();

        if (! $owned) {
            throw NotAParticipant::make();
        }
    }

    private function assertContent(Composition $composition, BodyFormat $format): void
    {
        $formats = array_filter((array) config('inbox.body.allowed_formats', ['html', 'markdown']), 'is_string');

        if (! in_array($format->value, $formats, true)) {
            throw ContentRejected::make('Body format is not allowed.');
        }

        if (mb_strlen($composition->subject) > (int) config('inbox.subject_max_length', 255)) {
            throw ContentRejected::make('Subject is too long.');
        }

        if (mb_strlen($composition->body) > (int) config('inbox.body.max_length', 100_000)) {
            throw ContentRejected::make('Body is too long.');
        }
    }

    private function defaultFormat(): BodyFormat
    {
        return BodyFormat::tryFrom((string) config('inbox.body.format', 'html')) ?? BodyFormat::Html;
    }

    private function findByToken(Model $user, string $token): ?Message
    {
        return Message::query()
            ->where('sender_id', $this->key($user))
            ->where('client_token', $token)
            ->first();
    }

    private function asDraft(Message $message): Draft
    {
        return Draft::query()->whereKey($message->getKey())->firstOrFail();
    }

    private function prefixed(string $prefix, string $subject): string
    {
        return Str::startsWith(Str::lower($subject), Str::lower($prefix)) ? $subject : $prefix.' '.$subject;
    }

    /** Resolved per call so Event::fake() and late listeners apply. */
    private function dispatch(object $event): void
    {
        event($event);
    }

    private function key(Model $user): int|string
    {
        /** @var int|string */
        return $user->getKey();
    }
}
