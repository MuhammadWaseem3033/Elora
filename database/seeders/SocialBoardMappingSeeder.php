<?php

namespace Database\Seeders;

use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\SocialBoard;
use App\Models\SocialBoardMapping;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SocialBoardMappingSeeder extends Seeder
{
    public function run(): void
    {
        $mappingBank = [

            'Handbags & Purses' => [
                [Category::class, 'Accessories', 100],
                [BlogCategory::class, 'Fashion Guides', 100],
                [BlogCategory::class, 'Styling Tips', 90],
            ],

            'Winter Outfits' => [
                [Category::class, 'Seasonal', 100],
                [BlogCategory::class, 'Fashion Guides', 100],
                [BlogCategory::class, 'Outfit Inspiration', 90],
                [BlogCategory::class, 'Styling Tips', 90],
            ],

            'Jewelry & Accessories' => [
                [Category::class, 'Accessories', 100],
                [BlogCategory::class, 'Styling Tips', 100],
                [BlogCategory::class, 'Fashion Guides', 90],
            ],

            'Summer Outfits' => [
                [Category::class, 'Seasonal', 100],
                [BlogCategory::class, 'Outfit Inspiration', 100],
                [BlogCategory::class, 'Styling Tips', 90],
            ],

            'Luxury Fashion' => [
                [Category::class, 'Luxury Style', 100],
                [BlogCategory::class, 'Fashion Trends', 100],
                [BlogCategory::class, 'Fashion Guides', 100],
                [BlogCategory::class, 'Styling Tips', 90],
            ],

            'Wedding Dresses' => [
                [BlogCategory::class, 'Fashion Guides', 100],
                [BlogCategory::class, 'Styling Tips', 100],
            ],

            'Dresses' => [
                [BlogCategory::class, 'Styling Tips', 100],
            ],

            'Outfit Ideas' => [
                [BlogCategory::class, 'Fashion Guides', 90],
            ],

            'Outfit Inspo' => [
                [BlogCategory::class, 'Fashion Guides', 90],
            ],

        ];

        $created = 0;
        $existing = 0;
        $skipped = 0;
        $matchedBoards = 0;

        DB::transaction(function () use (
            $mappingBank,
            &$created,
            &$existing,
            &$skipped,
            &$matchedBoards
        ) {
            foreach ($mappingBank as $boardName => $mappings) {

                $boards = SocialBoard::query()
                    ->where('platform', 'pinterest')
                    ->where('is_active', true)
                    ->where('privacy', 'PUBLIC')
                    ->whereRaw(
                        'LOWER(TRIM(name)) = ?',
                        [mb_strtolower(trim($boardName))]
                    )
                    ->get();

                if ($boards->isEmpty()) {
                    $this->command->warn(
                        "Board not found: {$boardName}"
                    );

                    $skipped += count($mappings);

                    continue;
                }

                if ($boards->count() > 1) {
                    $this->command->warn(
                        "Multiple matching boards: {$boardName}. Skipped."
                    );

                    $skipped += count($mappings);

                    continue;
                }

                $board = $boards->first();

                $matchedBoards++;

                foreach ($mappings as $mapping) {

                    [$modelClass, $categoryName, $priority] = $mapping;

                    $categories = $modelClass::query()
                        ->where('is_active', true)
                        ->whereRaw(
                            'LOWER(TRIM(name)) = ?',
                            [mb_strtolower(trim($categoryName))]
                        )
                        ->get();

                    if ($categories->count() !== 1) {
                        $this->command->warn(
                            "Category missing or ambiguous: {$categoryName}"
                        );

                        $skipped++;

                        continue;
                    }

                    $category = $categories->first();

                    $record = SocialBoardMapping::firstOrCreate(
                        [
                            'social_board_id' => $board->id,
                            'mappable_type' => $category->getMorphClass(),
                            'mappable_id' => $category->id,
                        ],
                        [
                            'priority' => $priority,
                            'is_active' => true,
                        ]
                    );

                    if ($record->wasRecentlyCreated) {
                        $created++;

                        $this->command->info(
                            "Created: {$boardName} -> {$categoryName}"
                        );
                    } else {
                        $existing++;
                    }
                }
            }
        });

        $this->command->newLine();

        $this->command->info(
            'Pinterest board mapping import completed.'
        );

        $this->command->table(
            ['Metric', 'Count'],
            [
                ['Matched Boards', $matchedBoards],
                ['Created Mappings', $created],
                ['Existing Mappings', $existing],
                ['Skipped Mappings', $skipped],
                [
                    'Total Pinterest Mappings',
                    SocialBoardMapping::query()
                        ->whereHas('socialBoard', function ($query) {
                            $query->where('platform', 'pinterest');
                        })
                        ->count(),
                ],
            ]
        );
    }
}