<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Filament\V4\Resources;

use Filament\Actions\Action;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Kurt\Modules\Inbox\Enums\BlockType;
use Kurt\Modules\Inbox\Filament\V4\Resources\BlockResource\Pages;
use Kurt\Modules\Inbox\Models\Block;
use Kurt\Modules\Inbox\Support\InboxManager;
use Kurt\Modules\Inbox\Support\Trans;

/** Admin view of user junk and block rules, with removal. */
class BlockResource extends Resource
{
    protected static ?string $model = Block::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-no-symbol';

    public static function getNavigationGroup(): ?string
    {
        return Trans::get('admin.navigation_group');
    }

    public static function getNavigationLabel(): string
    {
        return Trans::get('admin.blocks');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label(Trans::get('admin.user'))
                    ->placeholder('-'),
                TextColumn::make('blockedUser.name')
                    ->label(Trans::get('admin.blocked_user'))
                    ->placeholder('-'),
                TextColumn::make('type')
                    ->label(Trans::get('admin.type'))
                    ->badge()
                    ->formatStateUsing(fn (BlockType $state): string => $state->getLabel()),
                TextColumn::make('created_at')
                    ->label(Trans::get('admin.created_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('type')
                    ->options(collect(BlockType::cases())->mapWithKeys(fn (BlockType $type): array => [$type->value => $type->getLabel()])->all()),
            ])
            ->recordActions([
                Action::make('remove')
                    ->authorize('delete')
                    ->label(Trans::get('admin.remove'))
                    ->icon('heroicon-o-x-mark')
                    ->requiresConfirmation()
                    ->action(fn (Block $record) => app(InboxManager::class)->removeBlock($record)),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBlocks::route('/'),
        ];
    }
}
