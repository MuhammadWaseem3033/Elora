<?php

namespace App\Filament\Resources\SocialKeywords\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SocialKeywordsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([

                TextColumn::make('keyword')
                    ->label('Keyword')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap(),

                TextColumn::make('socialBoard.name')
                    ->label('Pinterest Board')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('danger'),

                TextColumn::make('keyword_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(
                        fn(string $state): string =>
                        match ($state) {
                            'primary' => 'Primary',
                            'secondary' => 'Secondary',
                            'long_tail' => 'Long-Tail',
                            default => ucfirst($state),
                        }
                    )
                    ->color(
                        fn(string $state): string =>
                        match ($state) {
                            'primary' => 'success',
                            'secondary' => 'info',
                            'long_tail' => 'warning',
                            default => 'gray',
                        }
                    ),

                TextColumn::make('search_volume')
                    ->label('Monthly Searches')
                    ->numeric()
                    ->sortable()
                    ->placeholder('Unknown'),

                TextColumn::make('trend_score')
                    ->label('Trend Score')
                    ->suffix('/100')
                    ->sortable()
                    ->placeholder('Unknown'),

                TextColumn::make('growth_percentage')
                    ->label('Growth')
                    ->numeric(decimalPlaces: 2)
                    ->suffix('%')
                    ->sortable()
                    ->color(
                        fn($state): string =>
                        match (true) {
                            $state === null => 'gray',
                            (float) $state > 0 => 'success',
                            (float) $state < 0 => 'danger',
                            default => 'gray',
                        }
                    )
                    ->placeholder('Unknown'),

                TextColumn::make('competition')
                    ->badge()
                    ->formatStateUsing(
                        fn(string $state): string =>
                        ucfirst($state)
                    )
                    ->color(
                        fn(string $state): string =>
                        match ($state) {
                            'low' => 'success',
                            'medium' => 'warning',
                            'high' => 'danger',
                            default => 'gray',
                        }
                    )
                    ->placeholder('Unknown'),

                TextColumn::make('country')
                    ->badge()
                    ->sortable(),

                TextColumn::make('language')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('season')
                    ->badge()
                    ->formatStateUsing(
                        fn(string $state): string =>
                        ucfirst($state)
                    )
                    ->sortable(),

                TextColumn::make('priority')
                    ->numeric()
                    ->sortable(),

                IconColumn::make('use_for_matching')
                    ->label('Matching')
                    ->boolean(),

                IconColumn::make('use_for_seo')
                    ->label('SEO')
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('data_source')
                    ->label('Research Source')
                    ->formatStateUsing(
                        fn(string $state): string =>
                        ucwords(str_replace('_', ' ', $state))
                    )
                    ->placeholder('Not researched')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('last_researched_at')
                    ->label('Last Research')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->placeholder('Not researched')
                    ->color(
                        fn($state): string =>
                        !$state || $state->lt(now()->subDays(30))
                            ? 'warning'
                            : 'success'
                    ),

                TextColumn::make('created_at')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

            ])
            ->filters([

                SelectFilter::make('social_board_id')
                    ->label('Pinterest Board')
                    ->relationship(
                        'socialBoard',
                        'name',
                        fn($query) =>
                        $query->where('platform', 'pinterest')
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('keyword_type')
                    ->label('Keyword Type')
                    ->options([
                        'primary' => 'Primary',
                        'secondary' => 'Secondary',
                        'long_tail' => 'Long-Tail',
                    ]),

                SelectFilter::make('country')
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
                    ]),

                SelectFilter::make('competition')
                    ->options([
                        'low' => 'Low',
                        'medium' => 'Medium',
                        'high' => 'High',
                    ]),

                SelectFilter::make('season')
                    ->options([
                        'evergreen' => 'Evergreen',
                        'spring' => 'Spring',
                        'summer' => 'Summer',
                        'autumn' => 'Autumn',
                        'winter' => 'Winter',
                        'wedding' => 'Wedding Season',
                        'holiday' => 'Holiday Season',
                        'eid' => 'Eid Season',
                    ]),

                TernaryFilter::make('use_for_matching')
                    ->label('Board Matching'),

                TernaryFilter::make('use_for_seo')
                    ->label('SEO Enabled'),

                TernaryFilter::make('is_active')
                    ->label('Active Status'),

            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('search_volume', 'desc')
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No SEO Keywords Found')
            ->emptyStateDescription(
                'Add researched keywords to improve Pinterest content targeting.'
            )
            ->emptyStateIcon('heroicon-o-key');
    }
}
