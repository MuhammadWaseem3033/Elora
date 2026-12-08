<?php

namespace App\Filament\Resources\SocialPublishingLogs\Pages;

use App\Filament\Resources\SocialPublishingLogs\SocialPublishingLogResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewSocialPublishingLog extends ViewRecord
{
    protected static string $resource = SocialPublishingLogResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
