<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Kurt\Modules\Inbox\Enums\RecipientType;
use Kurt\Modules\Inbox\Exceptions\ContentRejected;
use Kurt\Modules\Inbox\Exceptions\NoRecipients;
use Kurt\Modules\Inbox\Exceptions\NotAParticipant;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;

beforeEach(function () {
    Storage::fake('local');
    [$this->alice, $this->bob, $this->carol, $this->dave, $this->eve] = [
        $this->user('Alice'), $this->user('Bob'), $this->user('Carol'), $this->user('Dave'), $this->user('Eve'),
    ];
    $this->message = Inbox::send($this->alice, [
        'to' => [$this->bob->id], 'cc' => [$this->carol->id], 'bcc' => [$this->dave->id],
        'subject' => 'Plan', 'body' => '<p>Original</p>',
    ]);
    $this->entryOf = fn ($user) => Entry::query()->where('user_id', $user->id)->where('message_id', $this->message->id)->first();
});

it('replies to the sender in the same conversation', function () {
    $reply = Inbox::reply($this->bob, ($this->entryOf)($this->bob), ['body' => 'Sure']);

    expect($reply->conversation_id)->toBe($this->message->conversation_id)
        ->and($reply->parent_id)->toBe($this->message->id)
        ->and($reply->subject)->toBe('Re: Plan')
        ->and($reply->recipients->map(fn ($r) => [$r->user_id, $r->type])->all())->toBe([[$this->alice->id, RecipientType::To]]);

    $again = Inbox::reply($this->alice, Entry::query()->where('user_id', $this->alice->id)->where('message_id', $reply->id)->first(), ['body' => 'ok']);
    expect($again->subject)->toBe('Re: Plan');
});

it('reply all adds to and cc but never bcc', function () {
    $reply = Inbox::reply($this->bob, ($this->entryOf)($this->bob), ['body' => 'All'], all: true);

    expect($reply->recipients->pluck('user_id')->sort()->values()->all())->toBe([$this->alice->id, $this->carol->id])
        ->and($reply->recipients->pluck('type')->contains(RecipientType::Bcc))->toBeFalse();

    // A bcc recipient replying all writes to the sender only, so the others never learn of the bcc.
    $fromBcc = Inbox::reply($this->dave, ($this->entryOf)($this->dave), ['body' => 'x'], all: true);
    expect($fromBcc->recipients->pluck('user_id')->all())->toBe([$this->alice->id]);
});

it('refuses a reply or forward token that belongs to a draft', function () {
    Inbox::saveDraft($this->bob, ['subject' => 'd', 'client_token' => 'tok-1']);

    expect(fn () => Inbox::reply($this->bob, ($this->entryOf)($this->bob), ['body' => 'x', 'client_token' => 'tok-1']))
        ->toThrow(ContentRejected::class)
        ->and(fn () => Inbox::forward($this->bob, ($this->entryOf)($this->bob), ['to' => [$this->eve->id], 'body' => 'x', 'client_token' => 'tok-1']))
        ->toThrow(ContentRejected::class);
});

it('leaves no draft behind when a forward cannot be delivered', function () {
    $before = Message::withTrashed()->count();

    expect(fn () => Inbox::forward($this->bob, ($this->entryOf)($this->bob), ['body' => 'x']))
        ->toThrow(NoRecipients::class)
        ->and(Message::withTrashed()->count())->toBe($before);
});

it('the sender replying to their own message writes to the original addressees', function () {
    $entry = Entry::query()->where('user_id', $this->alice->id)->first();

    $reply = Inbox::reply($this->alice, $entry, ['body' => 'follow-up'], all: true);

    expect($reply->recipients->pluck('user_id')->sort()->values()->all())->toBe([$this->bob->id, $this->carol->id]);
});

it('refuses replies and forwards from users who never held the message', function () {
    expect(fn () => Inbox::reply($this->eve, $this->message, ['body' => 'x']))->toThrow(NotAParticipant::class)
        ->and(fn () => Inbox::forward($this->eve, $this->message, ['to' => [$this->eve->id]]))->toThrow(NotAParticipant::class)
        ->and(Gate::forUser($this->eve)->allows('reply', $this->message))->toBeFalse()
        ->and(Gate::forUser($this->bob)->allows('reply', $this->message))->toBeTrue();
});

it('refuses replies after the participant purged their copy, or to hidden messages', function () {
    Inbox::purge(($this->entryOf)($this->bob));
    expect(fn () => Inbox::reply($this->bob, $this->message, ['body' => 'x']))->toThrow(NotAParticipant::class);

    Inbox::hide($this->message);
    expect(fn () => Inbox::reply($this->carol, $this->message->fresh(), ['body' => 'x']))->toThrow(NotAParticipant::class)
        ->and(Gate::forUser($this->carol)->allows('view', $this->message->fresh()))->toBeFalse();
});

it('forwards into a new conversation with the original quoted and files copied', function () {
    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 'File', 'body' => 'see file']);
    Inbox::attach($this->alice, $draft, UploadedFile::fake()->createWithContent('notes.txt', 'hello world'));
    $original = Inbox::sendDraft($this->alice, $draft);

    $bobEntry = Entry::query()->where('user_id', $this->bob->id)->where('message_id', $original->id)->first();
    $forward = Inbox::forward($this->bob, $bobEntry, ['to' => [$this->eve->id], 'body' => 'FYI']);

    expect($forward->conversation_id)->not->toBe($original->conversation_id)
        ->and($forward->forwarded_from_id)->toBe($original->id)
        ->and($forward->subject)->toBe('Fwd: File')
        ->and($forward->body)->toContain('FYI')
        ->and($forward->body)->toContain('<blockquote>')
        ->and($forward->getMedia(Message::attachmentCollection()))->toHaveCount(1)
        ->and(Entry::query()->where('user_id', $this->eve->id)->where('message_id', $forward->id)->exists())->toBeTrue();
});

it('returns the first reply when a reply repeats its client token', function () {
    $entry = ($this->entryOf)($this->bob);

    $one = Inbox::reply($this->bob, $entry, ['body' => 'x', 'client_token' => 'r1']);
    $two = Inbox::reply($this->bob, $entry, ['body' => 'x', 'client_token' => 'r1']);
    $fwd1 = Inbox::forward($this->bob, $entry, ['to' => [$this->eve->id], 'client_token' => 'f1']);
    $fwd2 = Inbox::forward($this->bob, $entry, ['to' => [$this->eve->id], 'client_token' => 'f1']);

    expect($two->id)->toBe($one->id)->and($fwd2->id)->toBe($fwd1->id);
});
