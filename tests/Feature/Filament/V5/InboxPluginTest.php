<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Kurt\Modules\Core\Support\FilamentVersion;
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
