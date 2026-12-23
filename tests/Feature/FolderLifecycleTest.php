<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Events\EntryMarkedRead;
use Kurt\Modules\Inbox\Events\EntryMarkedUnread;
use Kurt\Modules\Inbox\Events\EntryMoved;
use Kurt\Modules\Inbox\Events\EntryPurged;
use Kurt\Modules\Inbox\Events\EntryRestored;
use Kurt\Modules\Inbox\Events\EntryStarred;
use Kurt\Modules\Inbox\Events\EntryTrashed;
use Kurt\Modules\Inbox\Events\EntryUnstarred;
use Kurt\Modules\Inbox\Events\MessageDeleted;
use Kurt\Modules\Inbox\Exceptions\InvalidMove;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Conversation;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Models\Recipient;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
    $this->message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'Hi', 'body' => 'Hello']);
    $this->bobEntry = Entry::query()->where('user_id', $this->bob->id)->sole();
    $this->aliceEntry = Entry::query()->where('user_id', $this->alice->id)->sole();
});

it('marks read and unread with events', function () {
    Event::fake([EntryMarkedRead::class, EntryMarkedUnread::class]);

    Inbox::markRead($this->bobEntry);
    expect($this->bobEntry->fresh()->isUnread())->toBeFalse();

    Inbox::markRead($this->bobEntry, false);
    expect($this->bobEntry->fresh()->isUnread())->toBeTrue();

    Inbox::markRead($this->bobEntry, false); // no-op, no extra event

    Event::assertDispatchedTimes(EntryMarkedRead::class, 1);
    Event::assertDispatchedTimes(EntryMarkedUnread::class, 1);
});

it('stars and unstars', function () {
    Event::fake([EntryStarred::class, EntryUnstarred::class]);

    Inbox::star($this->bobEntry);
    expect($this->bobEntry->fresh()->starred)->toBeTrue();
    Inbox::star($this->bobEntry, false);
    expect($this->bobEntry->fresh()->starred)->toBeFalse();

    Event::assertDispatched(EntryStarred::class);
    Event::assertDispatched(EntryUnstarred::class);
});

it('moves between folders but never into drafts, and sent only for the sender copy', function () {
    Event::fake([EntryMoved::class]);

    Inbox::move($this->bobEntry, Folder::Archive);
    expect($this->bobEntry->fresh()->folder)->toBe(Folder::Archive);
    Event::assertDispatched(EntryMoved::class, fn (EntryMoved $e) => $e->from === Folder::Inbox && $e->to === Folder::Archive);

    expect(fn () => Inbox::move($this->bobEntry, Folder::Drafts))->toThrow(InvalidMove::class)
        ->and(fn () => Inbox::move($this->bobEntry, Folder::Sent))->toThrow(InvalidMove::class);

    Inbox::move($this->aliceEntry, Folder::Archive);
    Inbox::move($this->aliceEntry, Folder::Sent);
    expect($this->aliceEntry->fresh()->folder)->toBe(Folder::Sent);
});

it('trashes and restores to the original folder', function () {
    Event::fake([EntryTrashed::class, EntryRestored::class]);

    Inbox::move($this->bobEntry, Folder::Archive);
    Inbox::move($this->bobEntry, Folder::Trash);

    $trashed = Entry::withTrashed()->find($this->bobEntry->id);
    expect($trashed->currentFolder())->toBe(Folder::Trash)
        ->and(Inbox::folder($this->bob, Folder::Trash)->pluck('id')->all())->toBe([$this->bobEntry->id])
        ->and(Inbox::folder($this->bob, Folder::Archive)->count())->toBe(0);

    Inbox::trash($trashed); // idempotent
    Inbox::restore($trashed);

    expect($trashed->fresh()->currentFolder())->toBe(Folder::Archive);
    Event::assertDispatchedTimes(EntryTrashed::class, 1);
    Event::assertDispatched(EntryRestored::class);

    Inbox::restore($trashed->fresh()); // not trashed: no-op
});

it('moving a trashed entry restores it into the target folder', function () {
    Inbox::trash($this->bobEntry);
    $entry = Entry::withTrashed()->find($this->bobEntry->id);

    Inbox::move($entry, Folder::Inbox);

    expect($entry->fresh()->isTrashed())->toBeFalse()->and($entry->fresh()->folder)->toBe(Folder::Inbox);
});

it('keeps the message until every participant purged it', function () {
    Event::fake([EntryPurged::class, MessageDeleted::class]);

    Inbox::trash($this->bobEntry);
    Inbox::purge(Entry::withTrashed()->find($this->bobEntry->id));

    expect(Message::query()->find($this->message->id))->not->toBeNull()
        ->and(Inbox::folder($this->bob, Folder::Trash)->count())->toBe(0);
    Event::assertNotDispatched(MessageDeleted::class);

    // The sender purges straight from Sent (no trash step needed).
    Inbox::purge($this->aliceEntry);

    expect(Message::withTrashed()->find($this->message->id))->toBeNull()
        ->and(Entry::withTrashed()->count())->toBe(0)
        ->and(Recipient::withTrashed()->count())->toBe(0)
        ->and(Conversation::withTrashed()->count())->toBe(0);
    Event::assertDispatchedTimes(EntryPurged::class, 2);
    Event::assertDispatched(MessageDeleted::class);
});

it('cannot restore a purged entry', function () {
    Inbox::purge($this->bobEntry);
    Inbox::purge($this->bobEntry); // idempotent

    Inbox::restore(Entry::withTrashed()->find($this->bobEntry->id));
})->throws(InvalidMove::class);

it('keeps the conversation while one of its messages remains', function () {
    $reply = Inbox::reply($this->bob, $this->bobEntry, ['body' => 'Thanks']);

    expect($reply->conversation_id)->toBe($this->message->conversation_id);

    Inbox::purge($this->bobEntry);
    Inbox::purge($this->aliceEntry);

    expect(Conversation::query()->find($this->message->conversation_id))->not->toBeNull();
});

it('purges trash older than the retention period on schedule', function () {
    Inbox::trash($this->bobEntry);
    Entry::withTrashed()->whereKey($this->bobEntry->id)->update(['deleted_at' => now()->subDays(31)]);
    Inbox::trash($this->aliceEntry); // fresh, kept

    $this->artisan('inbox:purge-trash')->expectsOutputToContain('Purged 1')->assertSuccessful();

    expect(Entry::withTrashed()->find($this->bobEntry->id)->isPurged())->toBeTrue()
        ->and(Entry::withTrashed()->find($this->aliceEntry->id)->isPurged())->toBeFalse();

    $this->artisan('inbox:purge-trash', ['--days' => 0])->assertSuccessful();
    expect(Message::withTrashed()->count())->toBe(0);

    $this->artisan('inbox:purge-trash', ['--days' => -1])->assertFailed();
});

it('registers the purge command on the scheduler', function () {
    $events = collect(app(Schedule::class)->events())
        ->map(fn ($event) => $event->command)
        ->filter(fn ($command) => str_contains((string) $command, 'inbox:purge-trash'));

    expect($events)->not->toBeEmpty();
});

it('applies the owner labels only', function () {
    $label = Inbox::createLabel($this->bob, 'Work', '#ff0000');
    $foreign = Inbox::createLabel($this->alice, 'Private');

    Inbox::syncLabels($this->bobEntry, [$label->id]);
    expect($this->bobEntry->fresh()->labels->pluck('name')->all())->toBe(['Work']);

    expect(fn () => Inbox::syncLabels($this->bobEntry, [$foreign->id]))->toThrow(InvalidMove::class);

    Inbox::deleteLabel($label);
    expect($this->bobEntry->fresh()->labels)->toBeEmpty();
});
