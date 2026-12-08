<?php

namespace App\Filament\Resources\SocialPosts\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MediaRelationManager extends RelationManager
{
    protected static string $relationship = 'media';

    protected static ?string $title = 'Post Media';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([

                Select::make('media_type')
                    ->label('Media Type')
                    ->options([
                        'image' => 'Image',
                        'video' => 'Video',
                    ])
                    ->default('image')
                    ->required()
                    ->live()
                    ->native(false),

                Select::make('platform')
                    ->label('Social Platform')
                    ->options([
                        'pinterest' => 'Pinterest',
                        'facebook' => 'Facebook',
                        'instagram' => 'Instagram',
                    ])
                    ->placeholder('All Platforms')
                    ->native(false),

                FileUpload::make('file_path')
                    ->label('Upload Media')
                    ->disk('public_uploads')
                    ->directory('images/social-posts')
                    ->visibility('public')
                    ->acceptedFileTypes(
                        fn (Get $get): array =>
                            $get('media_type') === 'video'
                                ? [
                                    'video/mp4',
                                    'video/quicktime',
                                ]
                                : [
                                    'image/jpeg',
                                    'image/png',
                                    'image/webp',
                                ]
                    )
                    ->maxSize(51200)
                    ->required()
                    ->columnSpanFull(),

                Textarea::make('alt_text')
                    ->label('SEO Alt Text')
                    ->rows(3)
                    ->maxLength(500)
                    ->columnSpanFull(),

                TextInput::make('sort_order')
                    ->label('Sort Order')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required(),

                Toggle::make('is_primary')
                    ->label('Primary Media')
                    ->default(false),

            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('file_path')
            ->columns([

                ImageColumn::make('file_path')
                    ->label('Preview')
                    ->disk('public_uploads')
                    ->visibility('public')
                    ->imageHeight(80)
                    ->imageWidth(60)
                    ->getStateUsing(
                        fn ($record) =>
                            $record->media_type === 'image'
                                ? $record->file_path
                                : null
                    ),

                TextColumn::make('media_type')
                    ->label('Media Type')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->color(
                        fn (string $state): string =>
                            $state === 'image' ? 'success' : 'info'
                    ),

                TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->formatStateUsing(
                        fn (string $state): string => ucfirst($state)
                    )
                    ->placeholder('All Platforms'),

                TextColumn::make('alt_text')
                    ->label('Alt Text')
                    ->limit(50)
                    ->wrap()
                    ->placeholder('No alt text'),

                IconColumn::make('is_primary')
                    ->label('Primary')
                    ->boolean(),

                TextColumn::make('width')
                    ->label('Width')
                    ->suffix(' px')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('height')
                    ->label('Height')
                    ->suffix(' px')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('sort_order')
                    ->label('Sort Order')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime('d M Y, h:i A')
                    ->toggleable(isToggledHiddenByDefault: true),

            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add Media')
                    ->visible(
                        fn (): bool =>
                            $this->getOwnerRecord()->status === 'draft'
                    )
                    ->mutateDataUsing(function (array $data): array {
                        abort_unless(
                            $this->getOwnerRecord()->fresh()->status === 'draft',
                            403
                        );

                        $data['disk'] = 'public_uploads';

                        return $data;
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(
                        fn (): bool =>
                            $this->getOwnerRecord()->status === 'draft'
                    )
                    ->mutateDataUsing(function (array $data): array {
                        abort_unless(
                            $this->getOwnerRecord()->fresh()->status === 'draft',
                            403
                        );

                        return $data;
                    }),

                DeleteAction::make()
                    ->visible(
                        fn (): bool =>
                            $this->getOwnerRecord()->status === 'draft'
                    )
                    ->before(function (): void {
                        abort_unless(
                            $this->getOwnerRecord()->fresh()->status === 'draft',
                            403
                        );
                    }),
            ])
            ->toolbarActions([])
            ->defaultSort('sort_order', 'asc')
            ->emptyStateHeading('No media added yet')
            ->emptyStateDescription(
                'Add images or videos for social media publishing.'
            )
            ->emptyStateIcon('heroicon-o-photo');
    }
}
