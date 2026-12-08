<?php

namespace App\Filament\Resources\SocialPublishingLogs\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SocialPublishingLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([

                Section::make('Publishing Information')
                    ->schema([

                        TextEntry::make('id')
                            ->label('Log ID'),

                        TextEntry::make('socialPostTarget.socialPost.title')
                            ->label('Social Post')
                            ->placeholder('Not available'),

                        TextEntry::make('platform')
                            ->label('Social Platform')
                            ->badge(),

                        TextEntry::make('action')
                            ->label('Action')
                            ->badge(),

                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->color(fn (string $state): string =>
                                match ($state) {
                                    'success' => 'success',
                                    'failed' => 'danger',
                                    'processing' => 'warning',
                                    default => 'gray',
                                }
                            ),

                        TextEntry::make('attempt_number')
                            ->label('Attempt Number'),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('API Information')
                    ->schema([

                        TextEntry::make('request_method')
                            ->label('Request Method')
                            ->badge()
                            ->placeholder('Not available'),

                        TextEntry::make('http_status_code')
                            ->label('HTTP Status Code')
                            ->badge()
                            ->placeholder('Not available'),

                        TextEntry::make('execution_time_ms')
                            ->label('Execution Time')
                            ->suffix(' ms')
                            ->placeholder('Not available'),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Error Information')
                    ->schema([

                        TextEntry::make('error_code')
                            ->label('Error Code')
                            ->placeholder('No error'),

                        TextEntry::make('error_message')
                            ->label('Error Message')
                            ->placeholder('No errors recorded')
                            ->columnSpanFull(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Execution Timeline')
                    ->schema([

                        TextEntry::make('started_at')
                            ->label('Started At')
                            ->dateTime('d M Y, h:i:s A')
                            ->placeholder('Not available'),

                        TextEntry::make('completed_at')
                            ->label('Completed At')
                            ->dateTime('d M Y, h:i:s A')
                            ->placeholder('Not available'),

                        TextEntry::make('created_at')
                            ->label('Created At')
                            ->dateTime('d M Y, h:i:s A'),

                        TextEntry::make('updated_at')
                            ->label('Updated At')
                            ->dateTime('d M Y, h:i:s A'),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

            ]);
    }
}
