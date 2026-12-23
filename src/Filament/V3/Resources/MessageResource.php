<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Filament\V3\Resources;

use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Kurt\Modules\Inbox\Filament\V3\Resources\MessageResource\Pages;
use Kurt\Modules\Inbox\Models\Message;
use Kurt\Modules\Inbox\Support\InboxManager;
use Kurt\Modules\Inbox\Support\Trans;

/**
 * Admin browsing and moderation of sent messages: hide for everyone, unhide,
 * purge. Drafts are private to their authors and never listed.
 */
class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static ?string $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $recordTitleAttribute = 'subject';

    public static function getNavigationGroup(): ?string
    {
        return Trans::get('admin.navigation_group');
    }

    public static function getNavigationLabel(): string
    {
        return Trans::get('admin.messages');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('subject')
                    ->label(Trans::get('admin.subject'))
                    ->limit(60)
                    ->searchable(),
                TextColumn::make('sender.name')
                    ->label(Trans::get('admin.sender'))
                    ->placeholder('-'),
                TextColumn::make('recipients_count')
                    ->counts('recipients')
                    ->label(Trans::get('admin.recipients')),
                TextColumn::make('sent_at')
                    ->label(Trans::get('admin.sent_at'))
                    ->dateTime()
                    ->sortable(),
                IconColumn::make('hidden_at')
                    ->label(Trans::get('admin.hidden'))
                    ->boolean()
                    ->getStateUsing(fn (Message $record): bool => $record->isHidden()),
                TextColumn::make('deleted_at')
                    ->label(Trans::get('admin.deleted_at'))
                    ->dateTime()
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->defaultSort('sent_at', 'desc')
            ->filters([
                TernaryFilter::make('hidden')
                    ->label(Trans::get('admin.hidden'))
                    ->nullable()
                    ->attribute('hidden_at'),
                TrashedFilter::make(),
            ])
            ->actions([
                Action::make('hide')
                    ->authorize('hide')
                    ->label(Trans::get('admin.hide'))
                    ->icon('heroicon-o-eye-slash')
                    ->requiresConfirmation()
                    ->visible(fn (Message $record): bool => ! $record->isHidden())
                    ->action(fn (Message $record) => app(InboxManager::class)->hide($record)),
                Action::make('unhide')
                    ->authorize('unhide')
                    ->label(Trans::get('admin.unhide'))
                    ->icon('heroicon-o-eye')
                    ->visible(fn (Message $record): bool => $record->isHidden())
                    ->action(fn (Message $record) => app(InboxManager::class)->hide($record, false)),
                Action::make('purge')
                    ->authorize('purge')
                    ->label(Trans::get('admin.purge'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(Trans::get('admin.purge_confirm'))
                    ->action(fn (Message $record) => app(InboxManager::class)->purgeMessage($record)),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('purge')
                        ->authorize('purge')
                        ->label(Trans::get('admin.purge'))
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription(Trans::get('admin.purge_confirm'))
                        ->action(function (Collection $records): void {
                            foreach ($records as $record) {
                                if ($record instanceof Message) {
                                    app(InboxManager::class)->purgeMessage($record);
                                }
                            }
                        }),
                ]),
            ]);
    }

    /**
     * @return Builder<Message>
     */
    public static function getEloquentQuery(): Builder
    {
        return Message::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNotNull('sent_at');
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMessages::route('/'),
        ];
    }
}
