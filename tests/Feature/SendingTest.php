<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Kurt\Modules\Inbox\Contracts\MessagingPolicy;
use Kurt\Modules\Inbox\Enums\EntryRole;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Enums\RecipientType;
use Kurt\Modules\Inbox\Events\DraftSaved;
use Kurt\Modules\Inbox\Events\MessageSent;
use Kurt\Modules\Inbox\Events\NewInboxMessage;
use Kurt\Modules\Inbox\Exceptions\AttachmentRejected;
use Kurt\Modules\Inbox\Exceptions\InvalidRecipients;
use Kurt\Modules\Inbox\Exceptions\NoRecipients;
use Kurt\Modules\Inbox\Exceptions\RecipientNotAllowed;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

it('sends a message and creates a sent entry and one inbox entry per recipient', function () {
    Event::fake([MessageSent::class, NewInboxMessage::class, DraftSaved::class]);
    [$alice, $bob, $carol, $dave] = [$this->user('Alice'), $this->user('Bob'), $this->user('Carol'), $this->user('Dave')];

    $message = Inbox::send($alice, [
        'to' => [$bob->id],
        'cc' => [$carol->id],
        'bcc' => [$dave->id],
        'subject' => 'Quarterly report',
        'body' => '<p>Hello <strong>team</strong></p>',
    ]);

    expect($message->isDraft())->toBeFalse()
        ->and($message->subject)->toBe('Quarterly report')
        ->and($message->preview)->toBe('Hello team')
        ->and($message->recipients()->count())->toBe(3);

    $sent = Entry::query()->where('user_id', $alice->id)->sole();
    expect($sent->folder)->toBe(Folder::Sent)
        ->and($sent->role)->toBe(EntryRole::Sender)
        ->and($sent->isUnread())->toBeFalse();

    foreach ([$bob, $carol, $dave] as $recipient) {
        $entry = Entry::query()->where('user_id', $recipient->id)->sole();
        expect($entry->folder)->toBe(Folder::Inbox)->and($entry->isUnread())->toBeTrue();
    }

    Event::assertDispatched(MessageSent::class);
    Event::assertDispatchedTimes(NewInboxMessage::class, 3);
});

it('deduplicates addressees with to over cc over bcc', function () {
    [$alice, $bob] = [$this->user('Alice'), $this->user('Bob')];

    $message = Inbox::send($alice, ['to' => [$bob->id], 'bcc' => [$bob->id], 'subject' => 's', 'body' => 'b']);

    expect($message->recipients()->sole()->type)->toBe(RecipientType::To);
});

it('rejects a message without recipients', function () {
    Inbox::send($this->user(), ['subject' => 's', 'body' => 'b']);
})->throws(NoRecipients::class);

it('rejects unknown recipients', function () {
    Inbox::send($this->user(), ['to' => [999], 'subject' => 's', 'body' => 'b']);
})->throws(InvalidRecipients::class);

it('leaves no draft behind when a send has no recipients', function () {
    expect(fn () => Inbox::send($this->user(), ['subject' => 's', 'body' => 'b']))
        ->toThrow(NoRecipients::class)
        ->and(Message::withTrashed()->count())->toBe(0);
});

it('rejects too many recipients', function () {
    config(['inbox.sending.max_recipients' => 1]);
    Inbox::send($this->user(), ['to' => [$this->user()->id, $this->user()->id], 'subject' => 's', 'body' => 'b']);
})->throws(InvalidRecipients::class);

it('asks the messaging policy before delivering', function () {
    app()->bind(MessagingPolicy::class, fn () => new class implements MessagingPolicy
    {
        public function canMessage(Model $from, Model $to): bool
        {
            return $to->getAttribute('name') !== 'Other tenant';
        }
    });

    $alice = $this->user('Alice');
    $other = $this->user('Other tenant');

    // Refused like an unknown id, before any draft is written.
    expect(fn () => Inbox::send($alice, ['to' => [$other->id], 'subject' => 's', 'body' => 'b']))
        ->toThrow(InvalidRecipients::class);

    expect(Message::withTrashed()->count())->toBe(0);

    // A draft saved before the rule changed is refused at delivery.
    $other->forceFill(['name' => 'Bob'])->save();
    $draft = Inbox::saveDraft($alice, ['to' => [$other->id], 'subject' => 's', 'body' => 'b']);
    $other->forceFill(['name' => 'Other tenant'])->save();

    expect(fn () => Inbox::sendDraft($alice, $draft))->toThrow(RecipientNotAllowed::class)
        ->and(Message::query()->sent()->count())->toBe(0);
});

it('lets a user write to themselves with separate sent and inbox copies', function () {
    $alice = $this->user('Alice');

    Inbox::send($alice, ['to' => [$alice->id], 'subject' => 'note', 'body' => 'b']);

    expect(Entry::query()->where('user_id', $alice->id)->pluck('folder')->map->value->sort()->values()->all())
        ->toBe(['inbox', 'sent']);
});

it('leaves no draft, entries or files behind when an attachment is rejected', function () {
    Storage::fake('local');
    $png = UploadedFile::fake()->image('ok.png', 4, 4);
    $zip = UploadedFile::fake()->createWithContent('a.zip', "PK\x03\x04".str_repeat("\0", 64));

    expect(fn () => Inbox::send($this->user(), ['to' => [$this->user()->id], 'subject' => 's', 'body' => 'b', 'attachments' => [$png, $zip]]))
        ->toThrow(AttachmentRejected::class)
        ->and(Message::withTrashed()->count())->toBe(0)
        ->and(Entry::withTrashed()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});
