<?php

namespace App\Filament\Resources\SocialPosts\RelationManagers;

use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TargetsRelationManager extends RelationManager
{
    protected static string $relationship = 'targets';

    protected static ?string $title = 'Publishing Targets';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([

                TextInput::make('platform')
                    ->label('Social Platform')
                    ->disabled(),

                TextInput::make('socialAccount.account_name')
                    ->label('Social Account')
                    ->disabled(),

                TextInput::make('board_name')
                    ->label('Pinterest Board')
                    ->disabled(),

                TextInput::make('board_id')
                    ->label('Board ID')
                    ->disabled(),

                TextInput::make('title')
                    ->label('Post Title')
                    ->disabled()
                    ->columnSpanFull(),

                Textarea::make('description')
                    ->label('Post Description')
                    ->rows(4)
                    ->disabled()
                    ->columnSpanFull(),

                TextInput::make('destination_url')
                    ->label('Destination URL')
                    ->disabled()
                    ->columnSpanFull(),

                TextInput::make('status')
                    ->label('Publishing Status')
                    ->disabled(),

                TextInput::make('external_post_id')
                    ->label('External Post ID')
                    ->disabled(),

                TextInput::make('external_post_url')
                    ->label('Published Post URL')
                    ->disabled()
                    ->columnSpanFull(),

                DateTimePicker::make('scheduled_at')
                    ->label('Scheduled At')
                    ->disabled(),

                DateTimePicker::make('published_at')
                    ->label('Published At')
                    ->disabled(),

                TextInput::make('attempts')
                    ->label('Publishing Attempts')
                    ->disabled(),

                TextInput::make('max_attempts')
                    ->label('Maximum Attempts')
                    ->disabled(),

                DateTimePicker::make('last_attempt_at')
                    ->label('Last Attempt')
                    ->disabled(),

                DateTimePicker::make('next_retry_at')
                    ->label('Next Retry')
                    ->disabled(),

                TextInput::make('error_code')
                    ->label('Error Code')
                    ->disabled(),

                Textarea::make('last_error')
                    ->label('Last Error')
                    ->rows(4)
                    ->disabled()
                    ->columnSpanFull(),

            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('platform')
            ->columns([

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

                TextColumn::make('socialAccount.account_name')
                    ->label('Social Account')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('board_name')
                    ->label('Pinterest Board')
                    ->placeholder('Not applicable')
                    ->searchable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(
                        fn (string $state): string => match ($state) {
                            'draft' => 'gray',
                            'scheduled' => 'info',
                            'processing' => 'warning',
                            'published' => 'success',
                            'failed' => 'danger',
                            'cancelled' => 'gray',
                            default => 'gray',
                        }
                    ),

                TextColumn::make('attempts')
                    ->label('Attempts')
                    ->formatStateUsing(
                        fn ($state, $record): string =>
                            $state . ' / ' . $record->max_attempts
                    ),

                TextColumn::make('scheduled_at')
                    ->label('Scheduled At')
                    ->dateTime('d M Y, h:i A')
                    ->placeholder('Not scheduled')
                    ->sortable(),

                TextColumn::make('published_at')
                    ->label('Published At')
                    ->dateTime('d M Y, h:i A')
                    ->placeholder('Not published')
                    ->sortable(),

                TextColumn::make('external_post_url')
                    ->label('Published Post')
                    ->formatStateUsing(
                        fn (): string => 'View Post'
                    )
                    ->url(
                        fn ($record): ?string =>
                            $record->external_post_url
                    )
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->placeholder('Not available'),

                TextColumn::make('last_error')
                    ->label('Last Error')
                    ->limit(50)
                    ->color('danger')
                    ->placeholder('No errors')
                    ->toggleable(isToggledHiddenByDefault: true),

            ])
            ->headerActions([])
            ->recordActions([
                ViewAction::make()
                    ->mutateRecordDataUsing(function (array $data, $record): array {
                        $data['socialAccount']['account_name'] =
                            $record->socialAccount?->account_name;

                        return $data;
                    }),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No publishing targets yet')
            ->emptyStateDescription(
                'Publishing targets will appear when social publishing is configured.'
            )
            ->emptyStateIcon('heroicon-o-paper-airplane');
    }
}
