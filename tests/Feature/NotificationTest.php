<?php

declare(strict_types=1);

use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Notifications\NewInboxMessageNotification;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
});

it('sends no notification unless enabled', function () {
    Notification::fake();

    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);

    Notification::assertNothingSent();
});

it('does not notify about mail that lands in junk', function () {
    Notification::fake();
    config(['inbox.notifications.enabled' => true]);
    Inbox::markJunk($this->bob, $this->alice);

    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);

    Notification::assertNothingSent();
});

it('escapes Markdown in the mail lines so a subject cannot become a link', function () {
    Notification::fake();
    config(['inbox.notifications.enabled' => true, 'inbox.notifications.channels' => ['mail']]);

    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => '[Verify](https://evil.example)', 'body' => '**urgent** <b>x</b>']);

    Notification::assertSentTo($this->bob, NewInboxMessageNotification::class, function (NewInboxMessageNotification $n) {
        $html = (string) Markdown::parse(implode("\n\n", $n->toMail($this->bob)->introLines));

        return ! str_contains($html, '<a ') && ! str_contains($html, '<strong>') && str_contains($html, 'Verify');
    });
});

it('notifies each recipient through the configured channels', function () {
    Notification::fake();
    config(['inbox.notifications.enabled' => true, 'inbox.notifications.channels' => ['mail', 'database']]);

    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'Report', 'body' => 'Numbers inside']);

    Notification::assertSentTo($this->bob, NewInboxMessageNotification::class, function (NewInboxMessageNotification $n, array $channels) {
        $mail = $n->toMail($this->bob);

        return $channels === ['mail', 'database']
            && $mail instanceof MailMessage
            && $mail->subject === 'New message from Alice'
            && in_array('Numbers inside', $mail->introLines, true);
    });
    Notification::assertNotSentTo($this->alice, NewInboxMessageNotification::class);
});

it('has a Turkish subject line', function () {
    app()->setLocale('tr');
    Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);

    $n = new NewInboxMessageNotification(Entry::query()->where('user_id', $this->bob->id)->sole());

    expect($n->toMail($this->bob)->subject)->toBe('Alice size yeni bir mesaj gönderdi');
});
