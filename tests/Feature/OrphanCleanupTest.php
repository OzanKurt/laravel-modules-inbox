<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake('local');
    $this->alice = $this->user('Alice');
    $this->bob = $this->user('Bob');
    $this->carol = $this->user('Carol');
    $this->png = fn () => UploadedFile::fake()->image('a.png', 4, 4);
});

it('removes a deleted user\'s drafts, unheld messages and files but keeps copies others hold', function () {
    $shared = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'shared', 'body' => 'b', 'attachments' => [($this->png)()]]);
    $alone = Inbox::send($this->alice, ['to' => [$this->carol->id], 'subject' => 'alone', 'body' => 'b', 'attachments' => [($this->png)()]]);
    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 'draft', 'body' => 'b', 'attachments' => [($this->png)()]]);
    $incoming = Inbox::send($this->bob, ['to' => [$this->alice->id], 'subject' => 'incoming', 'body' => 'b']);

    // Carol already purged her copy, so only Alice held "alone".
    Inbox::purge(Entry::query()->where('user_id', $this->carol->id)->firstOrFail());

    $files = Media::query()->get()->mapWithKeys(fn (Media $m) => [$m->model_id => $m->getPathRelativeToRoot()]);

    $this->alice->delete();

    expect(Message::withTrashed()->whereKey($draft->id)->exists())->toBeFalse()
        ->and(Message::withTrashed()->whereKey($alone->id)->exists())->toBeFalse()
        ->and(Message::withTrashed()->whereKey($shared->id)->exists())->toBeTrue()
        ->and(Message::withTrashed()->whereKey($incoming->id)->exists())->toBeTrue()
        ->and(Media::query()->pluck('model_id')->all())->toBe([$shared->id])
        ->and(Entry::withTrashed()->where('user_id', $this->alice->id)->count())->toBe(0)
        ->and(Inbox::folder($this->bob, Folder::Inbox)->count())->toBe(1);

    Storage::disk('local')->assertMissing($files[$draft->id]);
    Storage::disk('local')->assertMissing($files[$alone->id]);
    Storage::disk('local')->assertExists($files[$shared->id]);
});

it('prunes messages and drafts orphaned by deletes that skipped model events', function () {
    $shared = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'shared', 'body' => 'b']);
    $alone = Inbox::send($this->alice, ['to' => [$this->carol->id], 'subject' => 'alone', 'body' => 'b', 'attachments' => [($this->png)()]]);
    $draft = Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 'draft', 'body' => 'b', 'attachments' => [($this->png)()]]);

    // A query-builder delete fires no model events: the FK cascade and null-on-delete run alone.
    DB::table('users')->whereIn('id', [$this->alice->id, $this->carol->id])->delete();

    expect(Message::withTrashed()->count())->toBe(3);

    $this->artisan('inbox:prune-orphans')->expectsOutputToContain('Pruned 2 orphaned inbox messages.')->assertSuccessful();

    expect(Message::withTrashed()->pluck('id')->all())->toBe([$shared->id])
        ->and(Media::query()->count())->toBe(0)
        ->and(Inbox::folder($this->bob, Folder::Inbox)->count())->toBe(1);

    $this->artisan('inbox:prune-orphans')->expectsOutputToContain('Pruned 0 orphaned inbox messages.')->assertSuccessful();
});

it('schedules the orphan prune next to the trash purge', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' ');

    expect($commands)->toContain('inbox:prune-orphans')->toContain('inbox:purge-trash');
});

it('keeps all inbox data when the user delete is vetoed', function () {
    $sent = Inbox::send($this->alice, ['to' => [$this->carol->id], 'subject' => 'alone', 'body' => 'b', 'attachments' => [($this->png)()]]);
    Inbox::purge(Entry::query()->where('user_id', $this->carol->id)->firstOrFail());
    Inbox::saveDraft($this->alice, ['to' => [$this->bob->id], 'subject' => 'draft', 'body' => 'b', 'attachments' => [($this->png)()]]);
    $entries = Entry::withTrashed()->where('user_id', $this->alice->id)->count();

    $this->alice::deleting(fn () => false);

    expect($this->alice->delete())->toBeFalse()
        ->and($this->alice->fresh())->not->toBeNull()
        ->and(Message::withTrashed()->count())->toBe(2)
        ->and(Media::query()->count())->toBe(2)
        ->and(Entry::withTrashed()->where('user_id', $this->alice->id)->count())->toBe($entries)
        ->and(Message::withTrashed()->whereKey($sent->id)->exists())->toBeTrue();
});

it('prunes only the deleted user\'s messages and leaves unrelated orphans to the command', function () {
    $alone = Inbox::send($this->alice, ['to' => [$this->bob->id], 'subject' => 'alone', 'body' => 'b']);
    Inbox::purge(Entry::query()->where('user_id', $this->bob->id)->firstOrFail());
    $dave = $this->user('Dave');
    $unrelated = Inbox::send($this->carol, ['to' => [$dave->id], 'subject' => 'unrelated', 'body' => 'b']);
    DB::table('users')->whereIn('id', [$this->carol->id, $dave->id])->delete();

    $this->alice->delete();

    expect(Message::withTrashed()->whereKey($alone->id)->exists())->toBeFalse()
        ->and(Message::withTrashed()->whereKey($unrelated->id)->exists())->toBeTrue();

    $this->artisan('inbox:prune-orphans')->expectsOutputToContain('Pruned 1 orphaned inbox messages.')->assertSuccessful();
});
