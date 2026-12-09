<?php

namespace App\Filament\Resources\SocialBoards\Pages;

use App\Filament\Resources\SocialBoards\SocialBoardResource;
use Filament\Resources\Pages\EditRecord;

class EditSocialBoard extends EditRecord
{
    protected static string $resource = SocialBoardResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [
            'is_active' => (bool) $data['is_active'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Board publishing settings updated successfully';
    }
}