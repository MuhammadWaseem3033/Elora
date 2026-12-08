<?php

namespace App\Filament\Resources\SocialPosts\Tables;

use App\Models\Article;
use App\Models\Design;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SocialPostsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([

                TextColumn::make('title')
                    ->label('Post Title')
                    ->searchable()
                    ->sortable()
                    ->limit(50)
                    ->wrap(),

                TextColumn::make('source_type')
                    ->label('Content Source')
                    ->badge()
                    ->formatStateUsing(
                        fn (?string $state): string => match ($state) {
                            Design::class => 'Fashion Design',
                            Article::class => 'Journal Article',
                            default => 'Manual Post',
                        }
                    )
                    ->color(
                        fn (?string $state): string => match ($state) {
                            Design::class => 'warning',
                            Article::class => 'info',
                            default => 'gray',
                        }
                    )
                    ->placeholder('Manual Post'),

                TextColumn::make('post_type')
                    ->label('Post Type')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(
                        fn (string $state): string => match ($state) {
                            'image' => 'success',
                            'video' => 'info',
                            'carousel' => 'warning',
                            default => 'gray',
                        }
                    ),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(
                        fn (string $state): string => match ($state) {
                            'draft' => 'gray',
                            'scheduled' => 'info',
                            'processing' => 'warning',
                            'published' => 'success',
                            'failed' => 'danger',
                            'cancelled' => 'gray',
                            default => 'gray',
                        }
                    )
                    ->sortable(),

                TextColumn::make('media_count')
                    ->label('Media')
                    ->counts('media')
                    ->badge()
                    ->color('gray')
                    ->sortable(),

                TextColumn::make('targets_count')
                    ->label('Targets')
                    ->counts('targets')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                IconColumn::make('is_automated')
                    ->label('Automated')
                    ->boolean()
                    ->sortable(),

                TextColumn::make('scheduled_at')
                    ->label('Scheduled At')
                    ->dateTime('d M Y, h:i A')
                    ->placeholder('Not scheduled')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('published_at')
                    ->label('Published At')
                    ->dateTime('d M Y, h:i A')
                    ->placeholder('Not published')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('last_error')
                    ->label('Last Error')
                    ->limit(60)
                    ->color('danger')
                    ->placeholder('No errors')
                    ->toggleable(isToggledHiddenByDefault: true),

            ])
            ->filters([

                SelectFilter::make('source_type')
                    ->label('Content Source')
                    ->options([
                        Design::class => 'Fashion Design',
                        Article::class => 'Journal Article',
                    ]),

                SelectFilter::make('post_type')
                    ->label('Post Type')
                    ->options([
                        'image' => 'Image',
                        'video' => 'Video',
                        'carousel' => 'Carousel',
                    ]),

                SelectFilter::make('status')
                    ->label('Publishing Status')
                    ->options([
                        'draft' => 'Draft',
                        'scheduled' => 'Scheduled',
                        'processing' => 'Processing',
                        'published' => 'Published',
                        'failed' => 'Failed',
                        'cancelled' => 'Cancelled',
                    ]),

                TernaryFilter::make('is_automated')
                    ->label('Automated Posts')
                    ->trueLabel('Automated')
                    ->falseLabel('Manual'),

            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No social posts available')
            ->emptyStateDescription(
                'Create a social post or generate one from website content.'
            )
            ->emptyStateIcon('heroicon-o-paper-airplane');
    }
}
