<?php

namespace App\Filament\Resources\SocialPublishingLogs;

use App\Filament\Resources\SocialPublishingLogs\Pages\ListSocialPublishingLogs;
use App\Filament\Resources\SocialPublishingLogs\Pages\ViewSocialPublishingLog;
use App\Filament\Resources\SocialPublishingLogs\Tables\SocialPublishingLogsTable;
use App\Filament\Resources\SocialPublishingLogs\Schemas\SocialPublishingLogInfolist;
use Filament\Schemas\Schema;
use App\Models\SocialPublishingLog;
use BackedEnum;
use UnitEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SocialPublishingLogResource extends Resource
{
    protected static ?string $model = SocialPublishingLog::class;

    protected static string|BackedEnum|null $navigationIcon =
    Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup =
    'Social Studio';

    protected static ?string $navigationLabel = 'Publishing Logs';

    protected static ?string $modelLabel = 'Publishing Log';

    protected static ?string $pluralModelLabel = 'Publishing Logs';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'action';

    public static function table(Table $table): Table
    {
        return SocialPublishingLogsTable::configure($table);
    }
    public static function infolist(Schema $schema): Schema
    {
        return SocialPublishingLogInfolist::configure($schema);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSocialPublishingLogs::route('/'),
            'view' => ViewSocialPublishingLog::route('/{record}'),
        ];
    }
}
