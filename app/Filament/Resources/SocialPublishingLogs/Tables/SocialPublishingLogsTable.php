<?php

namespace App\Filament\Resources\SocialPublishingLogs\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SocialPublishingLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([

                TextColumn::make('id')
                    ->label('Log ID')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('socialPostTarget.socialPost.title')
                    ->label('Social Post')
                    ->searchable()
                    ->limit(50)
                    ->wrap()
                    ->placeholder('Not available'),

                TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(
                        fn (string $state): string => match ($state) {
                            'pinterest' => 'danger',
                            'facebook' => 'info',
                            'instagram' => 'warning',
                            default => 'gray',
                        }
                    ),

                TextColumn::make('action')
                    ->label('Action')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string =>
                            ucwords(str_replace('_', ' ', $state))
                    ),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(
                        fn (string $state): string => match ($state) {
                            'success' => 'success',
                            'failed' => 'danger',
                            'processing' => 'warning',
                            default => 'gray',
                        }
                    )
                    ->sortable(),

                TextColumn::make('attempt_number')
                    ->label('Attempt')
                    ->sortable(),

                TextColumn::make('http_status_code')
                    ->label('HTTP Status')
                    ->badge()
                    ->color(
                        fn ($state): string => match (true) {
                            $state >= 200 && $state < 300 => 'success',
                            $state >= 400 => 'danger',
                            default => 'gray',
                        }
                    )
                    ->placeholder('—'),

                TextColumn::make('execution_time_ms')
                    ->label('Execution Time')
                    ->numeric()
                    ->suffix(' ms')
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('error_code')
                    ->label('Error Code')
                    ->color('danger')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('error_message')
                    ->label('Error Message')
                    ->limit(60)
                    ->wrap()
                    ->color('danger')
                    ->placeholder('No errors')
                    ->toggleable(),

                TextColumn::make('started_at')
                    ->label('Started At')
                    ->dateTime('d M Y, h:i:s A')
                    ->sortable()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('completed_at')
                    ->label('Completed At')
                    ->dateTime('d M Y, h:i:s A')
                    ->sortable()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),

            ])
            ->filters([

                SelectFilter::make('platform')
                    ->label('Social Platform')
                    ->options([
                        'pinterest' => 'Pinterest',
                        'facebook' => 'Facebook',
                        'instagram' => 'Instagram',
                    ]),

                SelectFilter::make('status')
                    ->label('Log Status')
                    ->options([
                        'success' => 'Success',
                        'failed' => 'Failed',
                        'processing' => 'Processing',
                    ]),

                SelectFilter::make('action')
                    ->label('Action')
                    ->options(fn (): array =>
                        \App\Models\SocialPublishingLog::query()
                            ->distinct()
                            ->orderBy('action')
                            ->pluck('action', 'action')
                            ->toArray()
                    ),

            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No publishing logs available')
            ->emptyStateDescription(
                'Publishing activity and API responses will appear here.'
            )
            ->emptyStateIcon('heroicon-o-clipboard-document-list');
    }
}
