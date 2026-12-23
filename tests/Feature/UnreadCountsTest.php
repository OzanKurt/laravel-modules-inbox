<?php

declare(strict_types=1);

use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
    $this->send = fn () => Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);
});

it('counts unread recipient entries per folder', function () {
    ($this->send)();
    ($this->send)();
    ($this->send)();
    [$a, $b] = Entry::query()->where('user_id', $this->bob->id)->get()->all();
    Inbox::move($a, Folder::Archive);
    Inbox::trash($b);

    expect(Inbox::unreadCounts($this->bob))->toMatchArray(['inbox' => 1, 'archive' => 1, 'trash' => 1, 'sent' => 0, 'drafts' => 0, 'junk' => 0])
        ->and(Inbox::unreadCounts($this->alice))->toMatchArray(['inbox' => 0, 'sent' => 0])
        ->and($this->bob->inboxUnreadCounts()['inbox'])->toBe(1);
});

it('serves counts from cache until an entry changes', function () {
    ($this->send)();
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(1);

    // A raw write bypasses observers: the cached value stays.
    Entry::query()->where('user_id', $this->bob->id)->update(['read_at' => now()]);
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(1);

    // A change through the model forgets the cache.
    Inbox::markRead(Entry::query()->where('user_id', $this->bob->id)->first(), false);
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(1);
    Inbox::markRead(Entry::query()->where('user_id', $this->bob->id)->first());
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(0);
});

it('invalidates on delivery, trash, restore, purge and moderation', function () {
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(0);

    $message = ($this->send)();
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(1);

    $entry = Entry::query()->where('user_id', $this->bob->id)->first();
    Inbox::trash($entry);
    expect(Inbox::unreadCounts($this->bob))->toMatchArray(['inbox' => 0, 'trash' => 1]);

    Inbox::restore($entry);
    expect(Inbox::unreadCounts($this->bob))->toMatchArray(['inbox' => 1, 'trash' => 0]);

    Inbox::hide($message);
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(0);

    Inbox::hide($message->fresh(), false);
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(1);

    $message->fresh()->delete();
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(0);

    Message::withTrashed()->find($message->id)->restore();
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(1);

    Inbox::purge($entry->fresh());
    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(0);
});

it('computes live when caching is disabled', function () {
    config(['inbox.cache.enabled' => false]);
    ($this->send)();
    Inbox::unreadCounts($this->bob);

    Entry::query()->where('user_id', $this->bob->id)->update(['read_at' => now()]);

    expect(Inbox::unreadCounts($this->bob)['inbox'])->toBe(0);
});
