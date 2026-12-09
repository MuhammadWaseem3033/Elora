<?php

namespace App\Filament\Imports;

use App\Models\SocialBoard;
use App\Models\SocialKeyword;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class SocialKeywordImporter extends Importer
{
    protected static ?string $model = SocialKeyword::class;

    public static function getColumns(): array
    {
        return [

            ImportColumn::make('social_board_id')
                ->label('Board ID')
                ->requiredMapping()
                ->numeric()
                ->rules([
                    'required',
                    'integer',
                    'exists:social_boards,id',
                ]),

            ImportColumn::make('keyword')
                ->requiredMapping()
                ->castStateUsing(
                    fn($state) => Str::lower(
                        trim((string) $state)
                    )
                )
                ->rules([
                    'required',
                    'string',
                    'max:191',
                ]),

            ImportColumn::make('country')
                ->requiredMapping()
                ->castStateUsing(
                    fn($state) => Str::upper(
                        trim((string) $state)
                    )
                )
                ->rules([
                    'required',
                    'in:GLOBAL,US,GB,CA,AU,PK,IN,AE,SA,DE,FR',
                ]),

            ImportColumn::make('language')
                ->requiredMapping()
                ->castStateUsing(
                    fn($state) => Str::lower(
                        trim((string) $state)
                    )
                )
                ->rules([
                    'required',
                    'in:en,ur,ar,fr,de',
                ]),

            ImportColumn::make('search_volume')
                ->numeric()
                ->ignoreBlankState()
                ->rules([
                    'nullable',
                    'integer',
                    'min:0',
                ]),

            ImportColumn::make('trend_score')
                ->numeric()
                ->ignoreBlankState()
                ->rules([
                    'nullable',
                    'integer',
                    'min:0',
                    'max:100',
                ]),

            ImportColumn::make('growth_percentage')
                ->numeric()
                ->ignoreBlankState()
                ->rules([
                    'nullable',
                    'numeric',
                    'min:-100',
                    'max:99999999.99',
                    'decimal:0,2',
                ]),

            ImportColumn::make('competition')
                ->ignoreBlankState()
                ->castStateUsing(
                    fn($state) => Str::lower(
                        trim((string) $state)
                    )
                )
                ->rules([
                    'nullable',
                    'in:low,medium,high',
                ]),

            ImportColumn::make('data_source')
                ->requiredMapping()
                ->rules([
                    'required',
                    'in:pinterest_trends,pinterest_predicts,pinterest_ads,pinsearch,google_trends,google_keyword_planner,manual_research,other',
                ]),

            ImportColumn::make('source_url')
                ->requiredMapping()
                ->rules([
                    'required',
                    'url:http,https',
                    'max:2048',
                ]),

            ImportColumn::make('last_researched_at')
                ->requiredMapping()
                ->rules([
                    'required',
                    'date',
                    'before_or_equal:now',
                ]),

        ];
    }

    /**
     * Find an existing keyword or prepare a new one.
     */
    public function resolveRecord(): SocialKeyword
    {
        $boardId = $this->data['social_board_id'] ?? null;

        $board = SocialBoard::query()
            ->whereKey($boardId)
            ->where('platform', 'pinterest')
            ->first();

        if (!$board) {
            throw new RowImportFailedException(
                'A valid Pinterest board is required.'
            );
        }

        $keyword = Str::lower(
            trim((string) ($this->data['keyword'] ?? ''))
        );

        $country = Str::upper(
            trim((string) ($this->data['country'] ?? ''))
        );

        $language = Str::lower(
            trim((string) ($this->data['language'] ?? ''))
        );

        return SocialKeyword::firstOrNew(
            [
                'social_board_id' => $board->id,
                'keyword' => $keyword,
                'country' => $country,
                'language' => $language,
            ],
            [
                'keyword_type' => 'long_tail',
                'season' => 'evergreen',
                'priority' => 100,
                'use_for_matching' => false,
                'use_for_seo' => true,
                'is_active' => false,
            ]
        );
    }

    /**
     * Prevent research imports without research metrics.
     */
    protected function beforeSave(): void
    {
        $hasResearchData = false;

        foreach (
            [
                'search_volume',
                'trend_score',
                'growth_percentage',
                'competition',
            ] as $field
        ) {

            if (filled($this->data[$field] ?? null)) {
                $hasResearchData = true;
                break;
            }
        }

        if (!$hasResearchData) {
            throw new RowImportFailedException(
                'At least one research metric is required.'
            );
        }

        $metadata = $this->record->metadata ?? [];

        $metadata['research_status'] = 'imported';
        $metadata['research_imported_at'] =
            now()->toIso8601String();

        $this->record->metadata = $metadata;
    }

    /**
     * Import completion notification.
     */
    public static function getCompletedNotificationBody(
        Import $import
    ): string {

        $body = 'SEO keyword research import completed. ';

        $body .= Number::format(
            $import->successful_rows
        ) . ' rows successfully imported.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {

            $body .= ' ' . Number::format(
                $failedRowsCount
            ) . ' rows failed to import.';
        }

        return $body;
    }
}
