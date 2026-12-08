<?php

namespace App\Filament\Resources\SocialAccounts\Pages;

use App\Filament\Resources\SocialAccounts\SocialAccountResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListSocialAccounts extends ListRecords
{
    protected static string $resource = SocialAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connectPinterest')
                ->label('Connect Pinterest')
                ->icon('heroicon-o-link')
                ->color('danger')
                ->url(
                    fn(): string => route(
                        'social.pinterest.connect'
                    )
                ),
        ];
    }
}
