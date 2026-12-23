<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Kurt\Modules\Inbox\Enums\BlockType;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Events\BlockRemoved;
use Kurt\Modules\Inbox\Events\NewInboxMessage;
use Kurt\Modules\Inbox\Events\UserBlocked;
use Kurt\Modules\Inbox\Events\UserMarkedJunk;
use Kurt\Modules\Inbox\Exceptions\InvalidRecipients;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Models\Entry;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
    $this->send = fn () => Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);
});

it('routes later messages from a junk-marked sender to junk', function () {
    Event::fake([UserMarkedJunk::class]);

    ($this->send)();
    Inbox::markJunk($this->bob, $this->alice);
    ($this->send)();

    expect(Entry::query()->where('user_id', $this->bob->id)->orderBy('id')->pluck('folder')->map->value->all())
        ->toBe(['inbox', 'junk']);
    Event::assertDispatched(UserMarkedJunk::class);
});

it('does not deliver messages from a blocked sender, silently', function () {
    Event::fake([UserBlocked::class, NewInboxMessage::class]);

    Inbox::block($this->bob, $this->alice->id);
    $message = ($this->send)();

    expect($message->isDraft())->toBeFalse()
        ->and(Entry::query()->where('user_id', $this->bob->id)->exists())->toBeFalse()
        ->and(Entry::query()->where('user_id', $this->alice->id)->sole()->folder)->toBe(Folder::Sent);
    Event::assertDispatched(UserBlocked::class);
    Event::assertNotDispatched(NewInboxMessage::class);
});

it('honours the junk and block switches', function () {
    Inbox::block($this->bob, $this->alice);
    config(['inbox.blocks.enabled' => false, 'inbox.junk.enabled' => false]);

    ($this->send)();

    expect(Entry::query()->where('user_id', $this->bob->id)->sole()->folder)->toBe(Folder::Inbox);

    config(['inbox.blocks.enabled' => false, 'inbox.junk.enabled' => true]);
    ($this->send)();
    expect(Entry::query()->where('user_id', $this->bob->id)->count())->toBe(2);
});

it('lifts a rule and switches junk to block on the same row', function () {
    Event::fake([BlockRemoved::class]);

    Inbox::markJunk($this->bob, $this->alice);
    Inbox::block($this->bob, $this->alice);
    expect(Block::query()->sole()->type)->toBe(BlockType::Block);

    Inbox::unblock($this->bob, $this->alice);
    Inbox::unblock($this->bob, $this->alice); // nothing left: no-op
    ($this->send)();

    expect(Entry::query()->where('user_id', $this->bob->id)->sole()->folder)->toBe(Folder::Inbox);
    Event::assertDispatchedTimes(BlockRemoved::class, 1);

    Inbox::markJunk($this->bob, $this->alice);
    expect(Block::withTrashed()->count())->toBe(1)->and(Block::query()->sole()->type)->toBe(BlockType::Junk);
});

it('refuses self-blocks and unknown users', function () {
    expect(fn () => Inbox::block($this->bob, $this->bob))->toThrow(InvalidRecipients::class)
        ->and(fn () => Inbox::markJunk($this->bob, 999))->toThrow(InvalidRecipients::class);
});
