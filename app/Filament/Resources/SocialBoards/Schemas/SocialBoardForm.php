<?php

namespace App\Filament\Resources\SocialBoards\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SocialBoardForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([

                Section::make('Board Information')
                    ->description(
                        'Board information synchronized from Pinterest.'
                    )
                    ->schema([

                        TextInput::make('name')
                            ->label('Board Name')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('platform')
                            ->label('Platform')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('board_id')
                            ->label('Pinterest Board ID')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('privacy')
                            ->label('Board Privacy')
                            ->disabled()
                            ->dehydrated(false),

                        Textarea::make('description')
                            ->label('Board Description')
                            ->rows(4)
                            ->disabled()
                            ->dehydrated(false)
                            ->columnSpanFull(),

                        TextInput::make('board_url')
                            ->label('Board URL')
                            ->disabled()
                            ->dehydrated(false)
                            ->columnSpanFull(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Board Statistics')
                    ->description(
                        'Statistics received from Pinterest.'
                    )
                    ->schema([

                        TextInput::make('pin_count')
                            ->label('Total Pins')
                            ->numeric()
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('follower_count')
                            ->label('Total Followers')
                            ->numeric()
                            ->disabled()
                            ->dehydrated(false),

                        DateTimePicker::make('last_synced_at')
                            ->label('Last Synchronized')
                            ->disabled()
                            ->dehydrated(false),

                    ])
                    ->columns(3)
                    ->columnSpanFull(),

                Section::make('Publishing Settings')
                    ->description(
                        'Manage automatic publishing for this board.'
                    )
                    ->schema([

                        Toggle::make('is_active')
                            ->label('Enable Automatic Publishing')
                            ->helperText(
                                'Allow ÉLORA Social Studio to publish content to this board when all publishing requirements are met.'
                            )
                            ->default(true),

                    ])
                    ->columnSpanFull(),

            ]);
    }
}