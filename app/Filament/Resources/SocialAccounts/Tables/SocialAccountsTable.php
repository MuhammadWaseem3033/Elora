<?php

namespace App\Filament\Resources\SocialAccounts\Tables;

use App\Models\SocialAccount;
use App\Services\Social\PinterestBoardSyncService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Throwable;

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

                TextColumn::make('boards_count')
                    ->label('Total Boards')
                    ->counts('boards')
                    ->badge()
                    ->color('info')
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

                Action::make('syncBoards')
                    ->label('Sync Boards')
                    ->icon('heroicon-o-arrow-path')
                    ->color('danger')
                    ->visible(
                        fn (SocialAccount $record): bool =>
                            $record->platform === 'pinterest'
                            && $record->isConnected()
                    )
                    ->requiresConfirmation()
                    ->modalHeading('Synchronize Pinterest Boards')
                    ->modalDescription(
                        'Fetch the latest Pinterest boards and synchronize them with ÉLORA Social Studio.'
                    )
                    ->modalSubmitActionLabel('Sync Now')
                    ->action(function (SocialAccount $record): void {

                        try {
                            $account = $record->fresh();

                            if (
                                !$account ||
                                $account->platform !== 'pinterest' ||
                                !$account->isConnected()
                            ) {
                                Notification::make()
                                    ->title('Pinterest account unavailable')
                                    ->body(
                                        'Please reconnect your Pinterest account.'
                                    )
                                    ->warning()
                                    ->send();

                                return;
                            }

                            $result = app(
                                PinterestBoardSyncService::class
                            )->sync($account);

                            Notification::make()
                                ->title('Pinterest boards synchronized')
                                ->body(
                                    'Total: ' . $result['total']
                                    . ' | Created: ' . $result['created']
                                    . ' | Updated: ' . $result['updated']
                                    . ' | Skipped: ' . $result['skipped']
                                    . ' | Missing: ' . $result['missing']
                                )
                                ->success()
                                ->send();

                        } catch (Throwable $exception) {

                            Notification::make()
                                ->title('Board synchronization failed')
                                ->body(
                                    'Unable to synchronize Pinterest boards. Please check the account connection and try again.'
                                )
                                ->danger()
                                ->send();
                        }
                    }),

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