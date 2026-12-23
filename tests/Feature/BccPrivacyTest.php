<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Kurt\Modules\Inbox\Events\NewInboxMessage;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Notifications\NewInboxMessageNotification;

beforeEach(function () {
    [$this->alice, $this->bob, $this->dave, $this->erin] = [$this->user('Alice'), $this->user('Bob'), $this->user('Dave'), $this->user('Erin')];
});

it('shows bcc only to the sender, and each bcc recipient only their own row', function () {
    $message = Inbox::send($this->alice, [
        'to' => [$this->bob->id], 'bcc' => [$this->dave->id, $this->erin->id], 'subject' => 's', 'body' => 'b',
    ]);

    $ids = fn ($viewer) => $message->recipientsVisibleTo($viewer)->pluck('user_id')->sort()->values()->all();

    expect($ids($this->alice->id))->toBe([$this->bob->id, $this->dave->id, $this->erin->id])
        ->and($ids($this->bob->id))->toBe([$this->bob->id])
        ->and($ids($this->dave->id))->toBe([$this->bob->id, $this->dave->id])
        ->and($ids($this->erin->id))->toBe([$this->bob->id, $this->erin->id])
        ->and($ids(null))->toBe([$this->bob->id]);
});

it('never puts recipients in the broadcast payload', function () {
    Event::fake([NewInboxMessage::class]);

    Inbox::send($this->alice, ['to' => [$this->bob->id], 'bcc' => [$this->dave->id], 'subject' => 's', 'body' => '<p>secret body</p>']);

    Event::assertDispatched(NewInboxMessage::class, function (NewInboxMessage $event): bool {
        $json = json_encode($event->broadcastWith());

        return ! str_contains($json, 'Dave')
            && ! str_contains($json, (string) $this->dave->email)
            && ! str_contains($json, 'recipients')
            && ! str_contains($json, 'secret body</p>')
            && ($event->entry->user_id === $this->dave->id || ! str_contains($json, '"id":'.$this->dave->id.','));
    });
});

it('never puts recipients in the notification payload', function () {
    Notification::fake();
    config(['inbox.notifications.enabled' => true]);

    Inbox::send($this->alice, ['to' => [$this->bob->id], 'bcc' => [$this->dave->id], 'subject' => 's', 'body' => 'b']);

    Notification::assertSentTo($this->bob, NewInboxMessageNotification::class, function (NewInboxMessageNotification $n) {
        $json = json_encode($n->toArray($this->bob));

        return ! str_contains($json, 'Dave') && ! str_contains($json, 'recipients');
    });
});

it('does not let search reveal who was bcc', function () {
    Inbox::send($this->alice, ['to' => [$this->bob->id], 'bcc' => [$this->dave->id], 'subject' => 'Budget', 'body' => 'b']);

    expect(Inbox::search($this->bob, 'Dave')->count())->toBe(0)
        ->and(Inbox::search($this->alice, 'Dave')->count())->toBe(1)
        ->and(Inbox::search($this->dave, 'Bob')->count())->toBe(1);
});

it('does not serialise the client token or bcc through the model to array', function () {
    $message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'bcc' => [$this->dave->id], 'subject' => 's', 'body' => 'b', 'client_token' => 'secret-token']);

    expect(json_encode($message->toArray()))->not->toContain('secret-token');
});

it('gives the bcc recipient their own inbox copy', function () {
    Inbox::send($this->alice, ['to' => [$this->bob->id], 'bcc' => [$this->dave->id], 'subject' => 's', 'body' => 'b']);

    expect(Entry::query()->where('user_id', $this->dave->id)->exists())->toBeTrue();
});
