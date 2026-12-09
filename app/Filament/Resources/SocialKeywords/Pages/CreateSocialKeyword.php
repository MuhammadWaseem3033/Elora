<?php

namespace App\Filament\Resources\SocialKeywords\Pages;

use App\Filament\Resources\SocialKeywords\SocialKeywordResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSocialKeyword extends CreateRecord
{
    protected static string $resource = SocialKeywordResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['keyword'] = mb_strtolower(
            trim($data['keyword'])
        );

        $data['country'] = strtoupper(
            $data['country'] ?? 'GLOBAL'
        );

        $data['language'] = strtolower(
            $data['language'] ?? 'en'
        );

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'SEO keyword created successfully.';
    }
}
