<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Kurt\Modules\Inbox\Events\AttachmentAdded;
use Kurt\Modules\Inbox\Events\AttachmentRemoved;
use Kurt\Modules\Inbox\Exceptions\AttachmentRejected;
use Kurt\Modules\Inbox\Exceptions\InvalidMove;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\AttachmentStore;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake('local');
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
    $this->draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 's', 'body' => 'b']);
    $this->png = fn (string $name = 'a.png') => UploadedFile::fake()->image($name, 4, 4);
});

it('stores an allowed file on the private disk under a random name', function () {
    Event::fake([AttachmentAdded::class]);

    $media = Inbox::attach($this->alice, $this->draft, ($this->png)('../../evil name.png'));

    expect($media->disk)->toBe('local')
        ->and($media->mime_type)->toBe('image/png')
        ->and($media->file_name)->not->toContain('evil')
        ->and($media->name)->toBe('evil name.png');
    Storage::disk('local')->assertExists($media->getPathRelativeToRoot());
    Event::assertDispatched(AttachmentAdded::class);
});

it('stores files outside any database transaction', function () {
    $levels = [];
    Event::listen('eloquent.creating: '.Media::class, function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });

    Inbox::send($this->alice, [
        'to' => [$this->bob->id], 'subject' => 's', 'body' => 'b',
        'attachments' => [($this->png)()],
    ]);

    expect($levels)->toBe([0]);
});

it('detects the type from the content, not the name or the client', function () {
    $fake = UploadedFile::fake()->createWithContent('photo.png', '<?php echo "x";');

    Inbox::attach($this->alice, $this->draft, $fake);
})->throws(AttachmentRejected::class);

it('accepts wildcard mime patterns', function () {
    config(['inbox.attachments.allowed_mimes' => ['image/*']]);

    expect(Inbox::attach($this->alice, $this->draft, ($this->png)())->mime_type)->toBe('image/png');
});

it('enforces the size limit', function () {
    config(['inbox.attachments.max_size_kb' => 1]);

    Inbox::attach($this->alice, $this->draft, UploadedFile::fake()->createWithContent('big.txt', str_repeat('a', 2048)));
})->throws(AttachmentRejected::class);

it('enforces the count limit', function () {
    config(['inbox.attachments.max_count' => 1]);
    Inbox::attach($this->alice, $this->draft, ($this->png)());

    Inbox::attach($this->alice, $this->draft, ($this->png)());
})->throws(AttachmentRejected::class);

it('enforces the per-user quota across messages', function () {
    config(['inbox.attachments.quota_kb' => 3]);
    Inbox::attach($this->alice, $this->draft, UploadedFile::fake()->createWithContent('a.txt', str_repeat('a', 2048)));
    $other = Inbox::saveDraft($this->alice, ['subject' => 'x', 'body' => 'y']);

    expect(app(AttachmentStore::class)->usedBytes($this->alice->id))->toBe(2048);

    Inbox::attach($this->alice, $other, UploadedFile::fake()->createWithContent('b.txt', str_repeat('b', 2048)));
})->throws(AttachmentRejected::class);

it('rejects files when attachments are disabled', function () {
    config(['inbox.attachments.enabled' => false]);

    Inbox::attach($this->alice, $this->draft, ($this->png)());
})->throws(AttachmentRejected::class);

it('detaches a file from its own draft only', function () {
    Event::fake([AttachmentRemoved::class]);
    $media = Inbox::attach($this->alice, $this->draft, ($this->png)());
    $other = Inbox::saveDraft($this->alice, ['subject' => 'x', 'body' => 'y']);

    expect(fn () => Inbox::detach($this->alice, $other, $media))->toThrow(InvalidMove::class);

    Inbox::detach($this->alice, $this->draft, $media);
    expect($this->draft->media()->count())->toBe(0);
    Event::assertDispatched(AttachmentRemoved::class);
});

it('keeps draft attachments once the draft is sent and deletes files with the message', function () {
    $media = Inbox::attach($this->alice, $this->draft, ($this->png)());
    $path = $media->getPathRelativeToRoot();
    $message = Inbox::sendDraft($this->alice, $this->draft);

    expect($message->getMedia(Message::attachmentCollection()))->toHaveCount(1);

    foreach (Entry::query()->get() as $entry) {
        Inbox::purge($entry);
    }

    Storage::disk('local')->assertMissing($path);
    expect(Media::query()->count())->toBe(0);
});

it('discarding a draft deletes its files', function () {
    $media = Inbox::attach($this->alice, $this->draft, ($this->png)());
    $path = $media->getPathRelativeToRoot();

    Inbox::discardDraft($this->alice, $this->draft);

    Storage::disk('local')->assertMissing($path);
});
