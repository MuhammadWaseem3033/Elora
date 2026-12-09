<?php

namespace App\Filament\Resources\SocialKeywords\Pages;

use App\Filament\Imports\SocialKeywordImporter;
use App\Filament\Resources\SocialKeywords\SocialKeywordResource;
use Filament\Actions\CreateAction;
use Filament\Actions\ImportAction;
use Filament\Resources\Pages\ListRecords;

class ListSocialKeywords extends ListRecords
{
    protected static string $resource = SocialKeywordResource::class;

    protected function getHeaderActions(): array
    {
        return [

            ImportAction::make()
                ->label('Import SEO Keywords')
                ->icon('heroicon-o-arrow-up-tray')
                ->importer(SocialKeywordImporter::class)
                ->color('success')
                ->chunkSize(100)
                ->maxRows(5000),

            CreateAction::make()
                ->label('Add SEO Keyword'),

        ];
    }
}
