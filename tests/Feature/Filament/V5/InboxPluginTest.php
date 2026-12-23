<?php

declare(strict_types=1);

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Kurt\Modules\Core\Support\FilamentVersion;
use Kurt\Modules\Inbox\Facades\Inbox;
use Kurt\Modules\Inbox\Filament\InboxPlugin;
use Kurt\Modules\Inbox\Filament\V5\Resources\BlockResource;
use Kurt\Modules\Inbox\Filament\V5\Resources\BlockResource\Pages\ListBlocks;
use Kurt\Modules\Inbox\Filament\V5\Resources\MessageResource;
use Kurt\Modules\Inbox\Filament\V5\Resources\MessageResource\Pages\ListMessages;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Models\Message;

beforeEach(function () {
    if (FilamentVersion::major() !== 5) {
        $this->markTestSkipped('Filament v5 is not installed.');
    }
});

it('dispatches the facade to the v5 plugin and registers both resources', function () {
    expect(InboxPlugin::make())->toBeInstanceOf(Kurt\Modules\Inbox\Filament\V5\InboxPlugin::class)
        ->and(InboxPlugin::make()->getId())->toBe('kurtmodules-inbox')
        ->and(Filament::getPanel('admin')->getResources())->toContain(MessageResource::class, BlockResource::class);

    $uris = collect(app('router')->getRoutes()->getRoutes())->map(fn ($route) => $route->uri())->all();
    expect($uris)->toContain('admin/messages', 'admin/blocks');
});

it('builds the message moderation table', function () {
    expect(MessageResource::getModel())->toBe(Message::class)
        ->and(MessageResource::canCreate())->toBeFalse()
        ->and(array_keys(MessageResource::getPages()))->toBe(['index'])
        ->and(MessageResource::getNavigationGroup())->toBe('Inbox')
        ->and(MessageResource::getNavigationLabel())->toBe('Messages')
        ->and(tableColumnNames(MessageResource::class, ListMessages::class))->toContain('subject', 'sender.name', 'recipients_count', 'sent_at', 'hidden_at')
        ->and(tableFilterNames(MessageResource::class, ListMessages::class))->toContain('hidden', 'trashed')
        ->and(tableActionNames(MessageResource::class, ListMessages::class))->toContain('hide', 'unhide', 'purge')
        ->and(tableBulkActionNames(MessageResource::class, ListMessages::class))->toContain('purge');
});

it('lists sent messages only, trashed included, never drafts', function () {
    Message::factory()->create();
    Message::factory()->draft()->create();
    Message::factory()->create()->delete();

    expect(MessageResource::getEloquentQuery()->count())->toBe(2);
});

it('builds the block table', function () {
    expect(BlockResource::getModel())->toBe(Block::class)
        ->and(BlockResource::canCreate())->toBeFalse()
        ->and(BlockResource::getNavigationLabel())->toBe('User blocks')
        ->and(BlockResource::getNavigationGroup())->toBe('Inbox')
        ->and(tableColumnNames(BlockResource::class, ListBlocks::class))->toContain('user.name', 'blockedUser.name', 'type', 'created_at')
        ->and(tableFilterNames(BlockResource::class, ListBlocks::class))->toContain('type')
        ->and(tableActionNames(BlockResource::class, ListBlocks::class))->toContain('remove')
        ->and(array_keys(BlockResource::getPages()))->toBe(['index']);
});

/**
 * @param  class-string  $resource
 * @param  class-string  $page
 */
function v5TableAction(string $resource, string $page, string $name, bool $bulk = false): Action
{
    $table = $resource::table(Table::make(app($page)));
    $actions = $bulk ? $table->getFlatBulkActions() : $table->getFlatActions();

    return $actions[$name];
}

it('denies both resources and every moderation action without the moderateInbox gate', function (bool $strict) {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::getPanel('admin')->strictAuthorization($strict);

    $message = Message::factory()->create();
    $block = Inbox::block($this->user('Alice'), $this->user('Bob'));
    $this->actingAs($this->user('Panel'));

    expect(MessageResource::canViewAny())->toBeFalse()
        ->and(MessageResource::canDelete($message))->toBeFalse()
        ->and(MessageResource::canForceDelete($message))->toBeFalse()
        ->and(MessageResource::canRestore($message))->toBeFalse()
        ->and(MessageResource::canEdit($message))->toBeFalse()
        ->and(MessageResource::canDeleteAny())->toBeFalse()
        ->and(BlockResource::canViewAny())->toBeFalse()
        ->and(BlockResource::canDelete($block))->toBeFalse()
        ->and(BlockResource::canEdit($block))->toBeFalse();

    foreach (['hide', 'unhide', 'purge'] as $name) {
        expect(v5TableAction(MessageResource::class, ListMessages::class, $name)->record($message)->isAuthorized())->toBeFalse();
    }

    expect(v5TableAction(MessageResource::class, ListMessages::class, 'purge', bulk: true)->isAuthorized())->toBeFalse()
        ->and(v5TableAction(BlockResource::class, ListBlocks::class, 'remove')->record($block)->isAuthorized())->toBeFalse();
})->with(['default' => false, 'strict authorization' => true]);

it('allows both resources and the moderation actions with the moderateInbox gate', function (bool $strict) {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::getPanel('admin')->strictAuthorization($strict);
    Gate::define('moderateInbox', fn ($user) => $user->name === 'Moderator');

    $message = Message::factory()->create();
    $block = Inbox::block($this->user('Alice'), $this->user('Bob'));
    $this->actingAs($this->user('Moderator'));

    expect(MessageResource::canViewAny())->toBeTrue()
        ->and(MessageResource::canEdit($message))->toBeFalse()
        ->and(BlockResource::canViewAny())->toBeTrue()
        ->and(BlockResource::canDelete($block))->toBeTrue();

    foreach (['hide', 'unhide', 'purge'] as $name) {
        expect(v5TableAction(MessageResource::class, ListMessages::class, $name)->record($message)->isAuthorized())->toBeTrue();
    }

    expect(v5TableAction(MessageResource::class, ListMessages::class, 'purge', bulk: true)->isAuthorized())->toBeTrue()
        ->and(v5TableAction(BlockResource::class, ListBlocks::class, 'remove')->record($block)->isAuthorized())->toBeTrue();
})->with(['default' => false, 'strict authorization' => true]);

it('labels the trashed column through the translations', function () {
    $table = MessageResource::table(Table::make(app(ListMessages::class)));

    expect($table->getColumn('deleted_at')->getLabel())->toBe('Deleted');
});
