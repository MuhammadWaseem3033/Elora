<?php

namespace App\Filament\Resources\SocialKeywords;

use App\Filament\Resources\SocialKeywords\Pages\CreateSocialKeyword;
use App\Filament\Resources\SocialKeywords\Pages\EditSocialKeyword;
use App\Filament\Resources\SocialKeywords\Pages\ListSocialKeywords;
use App\Filament\Resources\SocialKeywords\Schemas\SocialKeywordForm;
use App\Filament\Resources\SocialKeywords\Tables\SocialKeywordsTable;
use Illuminate\Database\Eloquent\Model;
use App\Models\SocialKeyword;
use BackedEnum;
use UnitEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class SocialKeywordResource extends Resource
{
    protected static ?string $model = SocialKeyword::class;

    protected static string|BackedEnum|null $navigationIcon =
    Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup =
    'Social Studio';

    protected static ?string $navigationLabel = 'SEO Keywords';

    protected static ?string $modelLabel = 'SEO Keyword';

    protected static ?string $pluralModelLabel = 'SEO Keywords';

    protected static ?string $recordTitleAttribute = 'keyword';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return SocialKeywordForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SocialKeywordsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSocialKeywords::route('/'),
            'create' => CreateSocialKeyword::route('/create'),
            'edit' => EditSocialKeyword::route('/{record}/edit'),
        ];
    }
    public static function canDelete(
        Model $record
    ): bool {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
