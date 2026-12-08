<?php

namespace App\Filament\Resources\SocialPublishingLogs\Pages;

use App\Filament\Resources\SocialPublishingLogs\SocialPublishingLogResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditSocialPublishingLog extends EditRecord
{
    protected static string $resource = SocialPublishingLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
