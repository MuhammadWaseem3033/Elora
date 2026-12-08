<?php

namespace App\Filament\Resources\SocialPublishingLogs\Pages;

use App\Filament\Resources\SocialPublishingLogs\SocialPublishingLogResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSocialPublishingLogs extends ListRecords
{
    protected static string $resource = SocialPublishingLogResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
