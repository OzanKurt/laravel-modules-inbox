<?php

declare(strict_types=1);

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Event;
use Kurt\Modules\Inbox\Events\NewInboxMessage;
use Kurt\Modules\Inbox\Facades\Inbox;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
});

it('broadcasts a preview to the recipient private channel only when enabled', function () {
    Event::fake([NewInboxMessage::class]);

    $message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'Hi', 'body' => '<p>Hello there</p>']);

    Event::assertDispatched(NewInboxMessage::class, function (NewInboxMessage $event) use ($message): bool {
        $channels = $event->broadcastOn();
        $payload = $event->broadcastWith();

        return $event instanceof ShouldBroadcastNow
            && $event->broadcastWhen() === false
            && count($channels) === 1
            && $channels[0] instanceof PrivateChannel
            && $channels[0]->name === 'private-inbox.user.'.$this->bob->id
            && $event->broadcastAs() === 'inbox.message'
            && $payload['message_id'] === $message->id
            && $payload['preview'] === 'Hello there'
            && $payload['sender']['name'] === 'Alice'
            && array_keys($payload) === ['entry_id', 'message_id', 'conversation_id', 'folder', 'subject', 'preview', 'sender', 'sent_at'];
    });

    config(['inbox.broadcasting.enabled' => true]);
    Event::assertDispatched(NewInboxMessage::class, fn (NewInboxMessage $e) => $e->broadcastWhen());
});

it('authorises the user channel for its owner only', function () {
    require __DIR__.'/../../routes/channels.php';

    $callback = app(BroadcastManager::class)->driver()->getChannels()->get('inbox.user.{userId}');

    expect($callback($this->bob, $this->bob->id))->toBeTrue()
        ->and($callback($this->bob, $this->alice->id))->toBeFalse();
});
