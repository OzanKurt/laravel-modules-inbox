<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Kurt\Modules\Inbox\Enums\BodyFormat;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Events\DraftDiscarded;
use Kurt\Modules\Inbox\Events\DraftSaved;
use Kurt\Modules\Inbox\Events\MessageSent;
use Kurt\Modules\Inbox\Exceptions\ContentRejected;
use Kurt\Modules\Inbox\Exceptions\NotAParticipant;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Draft;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;

beforeEach(function () {
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
});

it('saves a draft that only its author holds', function () {
    Event::fake([DraftSaved::class]);

    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 'Draft', 'body' => 'WIP']);

    expect($draft->isDraft())->toBeTrue()
        ->and(Entry::query()->where('user_id', $this->alice->id)->sole()->folder)->toBe(Folder::Drafts)
        ->and(Entry::query()->where('user_id', $this->bob->id)->exists())->toBeFalse()
        ->and(Inbox::folder($this->alice, Folder::Drafts)->count())->toBe(1);

    Event::assertDispatched(DraftSaved::class);
});

it('edits a draft until it is sent', function () {
    $draft = Inbox::saveDraft($this->alice, ['subject' => 'v1', 'body' => 'one']);
    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 'v2', 'body' => 'two'], $draft);

    expect($draft->fresh()->subject)->toBe('v2')
        ->and($draft->conversation->fresh()->subject)->toBe('v2')
        ->and($draft->recipients()->count())->toBe(1);

    $message = Inbox::sendDraft($this->alice, $draft);

    expect($message->isDraft())->toBeFalse()
        ->and(Draft::query()->find($draft->id))->toBeNull()
        ->and(fn () => Inbox::saveDraft($this->alice, ['subject' => 'v3'], $draft))->toThrow(NotAParticipant::class);
});

it('refuses another user editing, sending or discarding a draft', function () {
    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);

    expect(fn () => Inbox::saveDraft($this->bob, ['subject' => 'x'], $draft))->toThrow(NotAParticipant::class)
        ->and(fn () => Inbox::sendDraft($this->bob, $draft))->toThrow(NotAParticipant::class)
        ->and(fn () => Inbox::discardDraft($this->bob, $draft))->toThrow(NotAParticipant::class)
        ->and(Gate::forUser($this->bob)->allows('update', $draft))->toBeFalse()
        ->and(Gate::forUser($this->bob)->allows('view', $draft))->toBeFalse()
        ->and(Gate::forUser($this->alice)->allows('send', $draft))->toBeTrue();
});

it('sends idempotently with a client token', function () {
    Event::fake([MessageSent::class]);
    $data = ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b', 'client_token' => 'tok-1'];

    $first = Inbox::send($this->alice, $data);
    $second = Inbox::send($this->alice, $data);

    expect($second->id)->toBe($first->id)
        ->and(Message::query()->count())->toBe(1)
        ->and(Entry::query()->where('user_id', $this->bob->id)->count())->toBe(1);
    Event::assertDispatchedTimes(MessageSent::class, 1);
});

it('sends a draft carrying a client token when send repeats the token', function () {
    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b', 'client_token' => 'tok-2']);

    $message = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'final', 'body' => 'b', 'client_token' => 'tok-2']);

    expect($message->id)->toBe($draft->id)->and($message->subject)->toBe('final')->and($message->isDraft())->toBeFalse();
});

it('does not deliver twice when two requests send the same draft', function () {
    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);
    $stale = Draft::query()->find($draft->id);

    $first = Inbox::sendDraft($this->alice, $draft);

    // The stale instance still says sent_at is null, as a racing request would.
    expect($stale->isDraft())->toBeTrue();
    $again = Inbox::sendDraft($this->alice, $stale);

    expect($again->id)->toBe($first->id)
        ->and(Entry::query()->where('user_id', $this->bob->id)->count())->toBe(1);
});

it('discards a draft, and trashing a draft entry discards it', function () {
    Event::fake([DraftDiscarded::class]);

    $draft = Inbox::saveDraft($this->alice, ['subject' => 's', 'body' => 'b']);
    Inbox::discardDraft($this->alice, $draft);
    expect(Message::withTrashed()->count())->toBe(0);

    Inbox::saveDraft($this->alice, ['subject' => 's2', 'body' => 'b']);
    Inbox::trash(Entry::query()->where('user_id', $this->alice->id)->sole());
    expect(Message::withTrashed()->count())->toBe(0);

    Event::assertDispatchedTimes(DraftDiscarded::class, 2);
});

it('keeps the markdown source for editing and stores sanitised html', function () {
    $draft = Inbox::saveDraft($this->alice, ['subject' => 's', 'body' => "# Title\n\n**bold** [x](javascript:alert(1))\n\n<script>x</script>", 'format' => 'markdown']);

    expect($draft->body_format)->toBe(BodyFormat::Markdown)
        ->and($draft->body_source)->toContain('# Title')
        ->and($draft->body)->toContain('<h1>Title</h1>')
        ->and($draft->body)->toContain('<strong>bold</strong>')
        ->and($draft->body)->not->toContain('<script')
        ->and($draft->body)->not->toContain('javascript:');
});

it('rejects a disallowed format and oversized content', function () {
    config(['inbox.body.allowed_formats' => ['html']]);
    expect(fn () => Inbox::saveDraft($this->alice, ['subject' => 's', 'body' => 'b', 'format' => 'markdown']))
        ->toThrow(ContentRejected::class);

    config(['inbox.subject_max_length' => 3]);
    expect(fn () => Inbox::saveDraft($this->alice, ['subject' => 'long', 'body' => 'b']))->toThrow(ContentRejected::class);

    config(['inbox.subject_max_length' => 255, 'inbox.body.max_length' => 3]);
    expect(fn () => Inbox::saveDraft($this->alice, ['subject' => 's', 'body' => 'long']))->toThrow(ContentRejected::class);
});
