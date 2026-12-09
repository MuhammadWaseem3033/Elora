<?php

namespace App\Filament\Resources\SocialBoards\Pages;

use App\Filament\Resources\SocialBoards\SocialBoardResource;
use Filament\Resources\Pages\ListRecords;

class ListSocialBoards extends ListRecords
{
    protected static string $resource = SocialBoardResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}