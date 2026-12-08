<?php

namespace App\Filament\Resources\SocialAccounts\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SocialAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([

                Section::make('Account Information')
                    ->description('Connected social media account details.')
                    ->schema([

                        TextInput::make('platform')
                            ->label('Platform')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('account_id')
                            ->label('Account ID')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('account_name')
                            ->label('Account Name')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('username')
                            ->label('Username')
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('profile_url')
                            ->label('Profile URL')
                            ->disabled()
                            ->dehydrated(false)
                            ->columnSpanFull(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Connection Information')
                    ->description('Monitor account connection and token expiry.')
                    ->schema([

                        TextInput::make('status')
                            ->label('Connection Status')
                            ->disabled()
                            ->dehydrated(false),

                        DateTimePicker::make('connected_at')
                            ->label('Connected At')
                            ->disabled()
                            ->dehydrated(false),

                        DateTimePicker::make('token_expires_at')
                            ->label('Access Token Expires At')
                            ->disabled()
                            ->dehydrated(false),

                        DateTimePicker::make('refresh_token_expires_at')
                            ->label('Refresh Token Expires At')
                            ->disabled()
                            ->dehydrated(false),

                        DateTimePicker::make('last_synced_at')
                            ->label('Last Synced At')
                            ->disabled()
                            ->dehydrated(false),

                        Textarea::make('last_error')
                            ->label('Last Connection Error')
                            ->disabled()
                            ->dehydrated(false)
                            ->rows(3)
                            ->columnSpanFull(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Account Settings')
                    ->description('Manage social account availability.')
                    ->schema([

                        Toggle::make('is_active')
                            ->label('Active Account')
                            ->helperText(
                                'Disable this account to pause automatic publishing.'
                            )
                            ->default(true),

                    ])
                    ->columnSpanFull(),

            ]);
    }
}
