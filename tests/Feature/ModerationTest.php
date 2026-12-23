<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Events\MessageDeleted;
use Kurt\Modules\Inbox\Events\MessageHidden;
use Kurt\Modules\Inbox\Events\MessageUnhidden;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
    $this->message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);
});

it('hides a message from every participant and brings it back', function () {
    Event::fake([MessageHidden::class, MessageUnhidden::class]);

    Inbox::hide($this->message);
    Inbox::hide($this->message); // no-op

    expect(Inbox::folder($this->bob, Folder::Inbox)->count())->toBe(0)
        ->and(Inbox::folder($this->alice, Folder::Sent)->count())->toBe(0)
        ->and(Gate::forUser($this->bob)->allows('view', Entry::query()->where('user_id', $this->bob->id)->first()))->toBeFalse();

    Inbox::hide($this->message, false);
    expect(Inbox::folder($this->bob, Folder::Inbox)->count())->toBe(1);

    Event::assertDispatchedTimes(MessageHidden::class, 1);
    Event::assertDispatched(MessageUnhidden::class);
});

it('purges a message for everyone', function () {
    Event::fake([MessageDeleted::class]);

    Inbox::purgeMessage($this->message);

    expect(Message::withTrashed()->count())->toBe(0)->and(Entry::withTrashed()->count())->toBe(0);
    Event::assertDispatched(MessageDeleted::class);
});

it('allows moderation only through the moderateInbox gate', function () {
    expect(Gate::forUser($this->alice)->allows('moderate', $this->message))->toBeFalse();

    Gate::define('moderateInbox', fn ($user) => $user->name === 'Alice');

    expect(Gate::forUser($this->alice)->allows('moderate', $this->message))->toBeTrue()
        ->and(Gate::forUser($this->bob)->allows('moderate', $this->message))->toBeFalse();
});
