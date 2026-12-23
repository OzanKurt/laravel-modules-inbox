<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Kurt\Modules\Core\Contracts\ModuleRegistry;
use Kurt\Modules\Inbox\Contracts\MessagingPolicy;
use Kurt\Modules\Inbox\Contracts\SearchDriver;
use Kurt\Modules\Inbox\Enums\BlockType;
use Kurt\Modules\Inbox\Enums\Folder;
use Kurt\Modules\Inbox\Enums\RecipientType;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Models\Draft;
use Kurt\Modules\Inbox\Models\Entry;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Policies\DraftPolicy;
use Kurt\Modules\Inbox\Policies\EntryPolicy;
use Kurt\Modules\Inbox\Policies\MessagePolicy;
use Kurt\Modules\Inbox\Support\AllowAllMessaging;
use Kurt\Modules\Inbox\Support\DatabaseSearch;
use Kurt\Modules\Inbox\Support\Participants;

it('merges config, registers the manifest and binds the defaults', function () {
    expect(config('inbox.attachments.max_size_kb'))->toBe(5_120)
        ->and(app(ModuleRegistry::class)->has('inbox'))->toBeTrue()
        ->and(app(MessagingPolicy::class))->toBeInstanceOf(AllowAllMessaging::class)
        ->and(app(SearchDriver::class))->toBeInstanceOf(DatabaseSearch::class);
});

it('registers policies and attachment abilities', function () {
    expect(Gate::getPolicyFor(Message::class))->toBeInstanceOf(MessagePolicy::class)
        ->and(Gate::getPolicyFor(Draft::class))->toBeInstanceOf(DraftPolicy::class)
        ->and(Gate::getPolicyFor(Entry::class))->toBeInstanceOf(EntryPolicy::class)
        ->and(Gate::has('inbox.attachment.download'))->toBeTrue();
});

it('registers no routes in headless mode', function () {
    expect(Route::has('inbox.api.messages.store'))->toBeFalse();
});

it('translates enum labels in English and Turkish', function () {
    expect(Folder::Inbox->getLabel())->toBe('Inbox')
        ->and(RecipientType::Bcc->getLabel())->toBe('Bcc')
        ->and(BlockType::Block->getLabel())->toBe('Blocked');

    app()->setLocale('tr');

    expect(Folder::Inbox->getLabel())->toBe('Gelen Kutusu')
        ->and(Folder::Trash->getLabel())->toBe('Çöp Kutusu');
});

it('keeps ownership columns out of mass assignment', function () {
    // Entries are totally guarded: any mass assignment is refused outright.
    expect(fn () => (new Entry)->fill(['user_id' => 99, 'folder' => 'inbox']))
        ->toThrow(MassAssignmentException::class);

    $message = new Message;
    $message->fill(['subject' => 's', 'sender_id' => 99, 'sent_at' => now(), 'hidden_at' => null]);

    expect(array_keys($message->getAttributes()))->toBe(['subject']);
});

it('ships publishable anonymous migrations', function () {
    $files = glob(__DIR__.'/../../database/migrations/*.php');

    expect($files)->toHaveCount(6);

    foreach ($files as $file) {
        expect(file_get_contents($file))->toContain('return new class extends Migration');
    }
});

it('presents users with and without the participant contract', function () {
    $user = $this->user('Ann');
    $plain = new class extends Model
    {
        protected $guarded = [];
    };
    $plain->forceFill(['id' => 7, 'name' => '']);

    expect(Participants::present($user))->toBe(['id' => $user->id, 'name' => 'Ann', 'avatar_url' => null])
        ->and(Participants::present($plain))->toBe(['id' => 7, 'name' => '7', 'avatar_url' => null])
        ->and(Participants::present(null))->toBeNull();
});

it('exposes inbox relations on the user model', function () {
    [$alice, $bob] = [$this->user('Alice'), $this->user('Bob')];
    Inbox::send($alice, ['to' => [$bob->id], 'subject' => 's', 'body' => 'b']);
    Inbox::createLabel($bob, 'L');
    Inbox::block($bob, $alice);

    expect($bob->inboxEntries()->count())->toBe(1)
        ->and($alice->inboxSentMessages()->count())->toBe(1)
        ->and($bob->inboxLabels()->count())->toBe(1)
        ->and($bob->inboxBlocks()->first()->blockedUser->is($alice))->toBeTrue()
        ->and($bob->inboxEntries()->first()->conversation->messages()->count())->toBe(1)
        ->and($bob->inboxLabels()->first()->user->is($bob))->toBeTrue()
        ->and($bob->getInboxAvatarUrl())->toBeNull();
});
