<?php

namespace App\Filament\Resources\SocialBoards\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SocialBoardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([

                ImageColumn::make('cover_image')
                    ->label('Cover')
                    ->square()
                    ->imageSize(55),

                TextColumn::make('name')
                    ->label('Board Name')
                    ->description(
                        fn ($record): string => $record->board_id
                    )
                    ->searchable(['name', 'board_id'])
                    ->sortable(),

                TextColumn::make('socialAccount.account_name')
                    ->label('Social Account')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(fn (string $state): string => match ($state) {
                        'pinterest' => 'danger',
                        'facebook' => 'info',
                        'instagram' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('privacy')
                    ->label('Privacy')
                    ->badge()
                    ->placeholder('Unknown')
                    ->color(fn (?string $state): string => match ($state) {
                        'PUBLIC' => 'success',
                        'SECRET' => 'danger',
                        'PROTECTED' => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('pin_count')
                    ->label('Total Pins')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('follower_count')
                    ->label('Followers')
                    ->numeric()
                    ->sortable()
                    ->toggleable(),

                IconColumn::make('is_active')
                    ->label('Auto Publishing')
                    ->boolean()
                    ->sortable(),

                TextColumn::make('last_synced_at')
                    ->label('Last Synced')
                    ->since()
                    ->placeholder('Never')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable()
                    ->toggleable(
                        isToggledHiddenByDefault: true
                    ),

            ])
            ->filters([

                SelectFilter::make('social_account_id')
                    ->label('Social Account')
                    ->relationship(
                        'socialAccount',
                        'account_name'
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('platform')
                    ->label('Platform')
                    ->options([
                        'pinterest' => 'Pinterest',
                        'facebook' => 'Facebook',
                        'instagram' => 'Instagram',
                    ]),

                SelectFilter::make('privacy')
                    ->label('Board Privacy')
                    ->options([
                        'PUBLIC' => 'Public',
                        'SECRET' => 'Secret',
                        'PROTECTED' => 'Protected',
                    ]),

                TernaryFilter::make('is_active')
                    ->label('Auto Publishing'),

            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('name', 'asc')
            ->emptyStateHeading('No social boards found')
            ->emptyStateDescription(
                'Go to Social Accounts and synchronize your Pinterest boards.'
            )
            ->emptyStateIcon('heroicon-o-rectangle-group');
    }
}