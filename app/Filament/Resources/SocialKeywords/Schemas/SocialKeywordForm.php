<?php

namespace App\Filament\Resources\SocialKeywords\Schemas;

use App\Models\SocialKeyword;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SocialKeywordForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([

                Section::make('Keyword Information')
                    ->description(
                        'Configure target keywords and audience.'
                    )
                    ->schema([

                        Select::make('social_board_id')
                            ->label('Pinterest Board')
                            ->relationship(
                                name: 'socialBoard',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn ($query) =>
                                    $query
                                        ->where('platform', 'pinterest')
                                        ->orderBy('name')
                            )
                            ->searchable()
                            ->preload()
                            ->required(),

                        TextInput::make('keyword')
                            ->label('Target Keyword')
                            ->required()
                            ->maxLength(191)
                            ->dehydrateStateUsing(
                                fn (string $state): string =>
                                    mb_strtolower(trim($state))
                            )
                            ->rules([
                                fn (Get $get, ?SocialKeyword $record): Closure =>
                                    function (
                                        string $attribute,
                                        $value,
                                        Closure $fail
                                    ) use ($get, $record): void {

                                        $exists = SocialKeyword::query()
                                            ->where(
                                                'social_board_id',
                                                $get('social_board_id')
                                            )
                                            ->where(
                                                'keyword',
                                                mb_strtolower(trim($value))
                                            )
                                            ->where(
                                                'country',
                                                $get('country')
                                            )
                                            ->where(
                                                'language',
                                                $get('language')
                                            )
                                            ->when(
                                                $record,
                                                fn ($query) =>
                                                    $query->where(
                                                        'id',
                                                        '!=',
                                                        $record->id
                                                    )
                                            )
                                            ->exists();

                                        if ($exists) {
                                            $fail(
                                                'This keyword already exists for the selected board, country and language.'
                                            );
                                        }
                                    },
                            ])
                            ->placeholder('e.g. winter outfit ideas'),

                        Select::make('keyword_type')
                            ->options([
                                'primary' => 'Primary Keyword',
                                'secondary' => 'Secondary Keyword',
                                'long_tail' => 'Long-Tail Keyword',
                            ])
                            ->default('primary')
                            ->required(),

                        Select::make('country')
                            ->label('Target Country')
                            ->options([
                                'GLOBAL' => 'Global',
                                'US' => 'United States',
                                'GB' => 'United Kingdom',
                                'CA' => 'Canada',
                                'AU' => 'Australia',
                                'PK' => 'Pakistan',
                                'IN' => 'India',
                                'AE' => 'United Arab Emirates',
                                'SA' => 'Saudi Arabia',
                                'DE' => 'Germany',
                                'FR' => 'France',
                            ])
                            ->default('GLOBAL')
                            ->searchable()
                            ->required(),

                        Select::make('language')
                            ->options([
                                'en' => 'English',
                                'ur' => 'Urdu',
                                'ar' => 'Arabic',
                                'fr' => 'French',
                                'de' => 'German',
                            ])
                            ->default('en')
                            ->required(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('SEO Research')
                    ->description(
                        'Enter researched keyword metrics only.'
                    )
                    ->schema([

                        TextInput::make('search_volume')
                            ->label('Monthly Search Volume')
                            ->integer()
                            ->minValue(0)
                            ->nullable()
                            ->helperText(
                                'Estimated monthly searches. Leave empty if unknown.'
                            ),

                        TextInput::make('trend_score')
                            ->label('Pinterest Trend Score')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100)
                            ->nullable()
                            ->helperText(
                                'Relative search interest from 0 to 100.'
                            ),

                        TextInput::make('growth_percentage')
                            ->label('Search Growth')
                            ->numeric()
                            ->minValue(-100)
                            ->maxValue(99999999.99)
                            ->suffix('%')
                            ->nullable(),

                        Select::make('competition')
                            ->options([
                                'low' => 'Low',
                                'medium' => 'Medium',
                                'high' => 'High',
                            ])
                            ->placeholder('Unknown')
                            ->nullable(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Keyword Configuration')
                    ->description(
                        'Control keyword usage in automatic publishing.'
                    )
                    ->schema([

                        Select::make('season')
                            ->options([
                                'evergreen' => 'Evergreen',
                                'spring' => 'Spring',
                                'summer' => 'Summer',
                                'autumn' => 'Autumn',
                                'winter' => 'Winter',
                                'wedding' => 'Wedding Season',
                                'holiday' => 'Holiday Season',
                                'eid' => 'Eid Season',
                            ])
                            ->default('evergreen')
                            ->required(),

                        TextInput::make('priority')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000)
                            ->default(100)
                            ->required()
                            ->helperText(
                                'Higher priority gives greater preference among relevant keywords.'
                            ),

                        Toggle::make('use_for_matching')
                            ->label('Use for Board Matching')
                            ->default(false)
                            ->helperText(
                                'Allow this keyword to help select a relevant Pinterest board.'
                            ),

                        Toggle::make('use_for_seo')
                            ->label('Use for SEO')
                            ->default(true)
                            ->helperText(
                                'Allow this keyword in relevant Pin titles and descriptions.'
                            ),

                        Toggle::make('is_active')
                            ->label('Active Keyword')
                            ->default(true),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Research Source')
                    ->description(
                        'Track keyword research sources and freshness.'
                    )
                    ->schema([

                        Select::make('data_source')
                            ->label('Data Source')
                            ->options([
                                'pinterest_trends' => 'Pinterest Trends',
                                'pinterest_predicts' => 'Pinterest Predicts',
                                'pinterest_ads' => 'Pinterest Ads',
                                'pinsearch' => 'Pinsearch',
                                'google_trends' => 'Google Trends',
                                'google_keyword_planner' => 'Google Keyword Planner',
                                'manual_research' => 'Manual Research',
                                'other' => 'Other',
                            ])
                            ->searchable()
                            ->nullable(),

                        TextInput::make('source_url')
                            ->label('Research Source URL')
                            ->url()
                            ->maxLength(2048)
                            ->nullable(),

                        DateTimePicker::make('last_researched_at')
                            ->label('Last Researched At')
                            ->maxDate(now())
                            ->seconds(false)
                            ->nullable(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

            ]);
    }
}