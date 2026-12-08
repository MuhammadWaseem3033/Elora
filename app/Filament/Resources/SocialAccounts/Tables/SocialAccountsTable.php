<?php

namespace App\Filament\Resources\SocialAccounts\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SocialAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([

                ImageColumn::make('profile_image')
                    ->label('Profile')
                    ->circular()
                    ->imageSize(45),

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
                    })
                    ->sortable(),

                TextColumn::make('account_name')
                    ->label('Account Name')
                    ->description(
                        fn ($record): ?string => $record->username
                            ? '@' . $record->username
                            : null
                    )
                    ->searchable(['account_name', 'username'])
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Connection Status')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(fn (string $state): string => match ($state) {
                        'connected' => 'success',
                        'disconnected' => 'gray',
                        'expired' => 'warning',
                        'error' => 'danger',
                        default => 'gray',
                    }),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),

                TextColumn::make('token_expires_at')
                    ->label('Token Expiry')
                    ->dateTime('d M Y, h:i A')
                    ->placeholder('Not available')
                    ->color(fn ($record): string =>
                        $record->isTokenExpired()
                            ? 'danger'
                            : 'gray'
                    )
                    ->sortable(),

                TextColumn::make('connected_at')
                    ->label('Connected At')
                    ->dateTime('d M Y, h:i A')
                    ->placeholder('Not connected')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('last_synced_at')
                    ->label('Last Synced')
                    ->since()
                    ->placeholder('Never')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

            ])
            ->filters([

                SelectFilter::make('platform')
                    ->label('Platform')
                    ->options([
                        'pinterest' => 'Pinterest',
                        'facebook' => 'Facebook',
                        'instagram' => 'Instagram',
                    ]),

                SelectFilter::make('status')
                    ->label('Connection Status')
                    ->options([
                        'connected' => 'Connected',
                        'disconnected' => 'Disconnected',
                        'expired' => 'Expired',
                        'error' => 'Error',
                    ]),

                TernaryFilter::make('is_active')
                    ->label('Active Account'),

            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No social accounts connected')
            ->emptyStateDescription(
                'Connect your social media accounts to start publishing.'
            )
            ->emptyStateIcon('heroicon-o-users');
    }
}
