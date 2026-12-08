<?php

namespace App\Filament\Resources\SocialPosts\Schemas;

use App\Models\Article;
use App\Models\Design;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SocialPostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([

                // Content Source

                Section::make('Content Source')
                    ->description(
                        'Select a fashion design or journal article.'
                    )
                    ->schema([

                        MorphToSelect::make('source')
                            ->label('Website Content')
                            ->types([
                                MorphToSelect\Type::make(Design::class)
                                    ->titleAttribute('title')
                                    ->label('Fashion Design'),

                                MorphToSelect\Type::make(Article::class)
                                    ->titleAttribute('title')
                                    ->label('Journal Article'),
                            ])
                            ->searchable()
                            ->preload()
                            ->columnSpanFull(),

                    ])
                    ->columnSpanFull(),

                // Post Information

                Section::make('Post Information')
                    ->description(
                        'Manage social media content and destination link.'
                    )
                    ->schema([

                        TextInput::make('title')
                            ->label('Post Title')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Textarea::make('description')
                            ->label('Post Description')
                            ->rows(5)
                            ->columnSpanFull(),

                        TextInput::make('destination_url')
                            ->label('Destination URL')
                            ->url()
                            ->maxLength(2048)
                            ->columnSpanFull(),

                        Select::make('post_type')
                            ->label('Post Type')
                            ->options([
                                'image' => 'Image',
                                'video' => 'Video',
                                'carousel' => 'Carousel',
                            ])
                            ->default('image')
                            ->required()
                            ->native(false),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                // SEO Information

                Section::make('SEO Information')
                    ->description(
                        'Manage targeted keywords and social media hashtags.'
                    )
                    ->schema([

                        TagsInput::make('keywords')
                            ->label('Target Keywords')
                            ->placeholder('Add keyword')
                            ->separator(',')
                            ->columnSpanFull(),

                        TagsInput::make('hashtags')
                            ->label('Hashtags')
                            ->placeholder('Add hashtag')
                            ->separator(',')
                            ->columnSpanFull(),

                    ])
                    ->columnSpanFull(),

                // Publishing Settings

                Section::make('Publishing Settings')
                    ->description(
                        'Manage publishing preferences and schedule.'
                    )
                    ->schema([

                        TextInput::make('status')
                            ->label('Publishing Status')
                            ->default('draft')
                            ->disabled()
                            ->dehydrated(false),

                        DateTimePicker::make('scheduled_at')
                            ->label('Scheduled At')
                            ->seconds(false)
                            ->native(false),

                        DateTimePicker::make('published_at')
                            ->label('Published At')
                            ->disabled()
                            ->dehydrated(false),

                        Toggle::make('is_automated')
                            ->label('Automatically Generated')
                            ->default(false)
                            ->disabled()
                            ->dehydrated(false),

                        Textarea::make('last_error')
                            ->label('Last Publishing Error')
                            ->disabled()
                            ->dehydrated(false)
                            ->rows(3)
                            ->columnSpanFull(),

                    ])
                    ->columns(2)
                    ->columnSpanFull(),

            ]);
    }
}
