<?php

namespace App\Filament\Resources\SocialBoards\RelationManagers;

use App\Models\Category;
use App\Models\BlogCategory;
use App\Models\SocialBoardMapping;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class MappingsRelationManager extends RelationManager
{
    protected static string $relationship = 'mappings';

    protected static ?string $title = 'Category Mappings';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([

                MorphToSelect::make('mappable')
                    ->label('Select Category')
                    ->types([

                        MorphToSelect\Type::make(Category::class)
                            ->label('Fashion Category')
                            ->titleAttribute('name'),

                        MorphToSelect\Type::make(BlogCategory::class)
                            ->label('Journal Category')
                            ->titleAttribute('name'),

                    ])
                    ->searchable()
                    ->preload()
                    ->required()
                    ->columnSpanFull(),

                TextInput::make('priority')
                    ->label('Publishing Priority')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(1000)
                    ->default(100)
                    ->required()
                    ->helperText(
                        'Higher priority receives greater preference.'
                    ),

                Toggle::make('is_active')
                    ->label('Active Mapping')
                    ->default(true),

            ]);
    }

    protected function validateMapping(
        array $data,
        ?SocialBoardMapping $record = null
    ): array {
        $type = $data['mappable_type'] ?? null;
        $id = $data['mappable_id'] ?? null;

        $allowedModels = [
            (new Category())->getMorphClass() => Category::class,
            (new BlogCategory())->getMorphClass() => BlogCategory::class,
        ];

        $model = $allowedModels[$type] ?? null;

        if (!$model || !$id || !$model::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages([
                'mappable_id' => 'Please select a valid category.',
            ]);
        }

        $query = $this->getOwnerRecord()
            ->mappings()
            ->where('mappable_type', $type)
            ->where('mappable_id', $id);

        if ($record) {
            $query->where('id', '!=', $record->id);
        }

        if ($query->exists()) {
            Notification::make()
                ->title('Category already mapped')
                ->body(
                    'This category is already assigned to this board.'
                )
                ->warning()
                ->send();

            throw ValidationException::withMessages([
                'mappable_id' => 'This category is already mapped.',
            ]);
        }

        return [
            'mappable_type' => $type,
            'mappable_id' => $id,
            'priority' => (int) ($data['priority'] ?? 100),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([

                TextColumn::make('mappable_type')
                    ->label('Category Type')
                    ->badge()
                    ->formatStateUsing(
                        fn(string $state): string => match ($state) {
                            (new Category())->getMorphClass()
                            => 'Fashion',

                            (new BlogCategory())->getMorphClass()
                            => 'Journal',

                            default => 'Unknown',
                        }
                    )
                    ->color(
                        fn(string $state): string => match ($state) {
                            (new Category())->getMorphClass()
                            => 'warning',

                            (new BlogCategory())->getMorphClass()
                            => 'info',

                            default => 'gray',
                        }
                    ),

                TextColumn::make('mappable.name')
                    ->label('Category Name')
                    ->placeholder('Category unavailable'),

                TextColumn::make('priority')
                    ->label('Priority')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Mapped At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),

            ])
            ->headerActions([

                CreateAction::make()
                    ->label('Assign Category')
                    ->mutateDataUsing(
                        fn(array $data): array =>
                        $this->validateMapping($data)
                    ),

            ])
            ->recordActions([

                EditAction::make()
                    ->mutateDataUsing(
                        fn(
                            array $data,
                            SocialBoardMapping $record
                        ): array =>
                        $this->validateMapping($data, $record)
                    ),

                DeleteAction::make()
                    ->label('Remove Mapping'),

            ])
            ->toolbarActions([])
            ->defaultSort('priority', 'desc')
            ->emptyStateHeading('No categories assigned')
            ->emptyStateDescription(
                'Assign fashion or journal categories to this Pinterest board.'
            );
    }
}
