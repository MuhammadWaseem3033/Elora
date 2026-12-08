<?php

namespace App\Filament\Resources\SocialPosts\Pages;

use App\Filament\Resources\SocialPosts\SocialPostResource;
use Filament\Resources\Pages\EditRecord;

class EditSocialPost extends EditRecord
{
    protected static string $resource = SocialPostResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset(
            $data['status'],
            $data['is_automated'],
            $data['published_at'],
            $data['created_by'],
            $data['last_error']
        );

        return $data;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Social post updated successfully';
    }
}
