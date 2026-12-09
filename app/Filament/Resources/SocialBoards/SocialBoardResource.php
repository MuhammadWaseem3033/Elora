<?php

namespace App\Filament\Resources\SocialBoards;

use App\Filament\Resources\SocialBoards\Pages\EditSocialBoard;
use App\Filament\Resources\SocialBoards\Pages\ListSocialBoards;
use App\Filament\Resources\SocialBoards\Schemas\SocialBoardForm;
use App\Filament\Resources\SocialBoards\Tables\SocialBoardsTable;
use App\Filament\Resources\SocialBoards\RelationManagers\MappingsRelationManager;
use App\Models\SocialBoard;
use BackedEnum;
use UnitEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SocialBoardResource extends Resource
{
    protected static ?string $model = SocialBoard::class;

    protected static string|BackedEnum|null $navigationIcon =
    Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup =
    'Social Studio';

    protected static ?string $navigationLabel = 'Social Boards';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return SocialBoardForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SocialBoardsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            MappingsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSocialBoards::route('/'),
            'edit' => EditSocialBoard::route('/{record}/edit'),
        ];
    }
}
