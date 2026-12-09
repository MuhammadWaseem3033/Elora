<?php

namespace Database\Seeders;

use App\Models\SocialBoard;
use App\Models\SocialKeyword;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SocialKeywordSeeder extends Seeder
{
    public function run(): void
    {
        $keywordBank = [

            'outfit ideas' => [
                'primary' => [
                    'outfit ideas',
                    'outfit',
                    'outfits',
                ],
                'matching' => [
                    'jeans',
                    'trousers',
                    'shirt',
                    'blouse',
                    'skirt',
                    'cardigan',
                    'sweater',
                    'blazer',
                    'jacket',
                    'coat',
                    'denim',
                    'vest',
                ],
                'seo' => [
                    'outfit ideas for women',
                    'classy outfits',
                    'winter outfit ideas',
                    'summer outfit ideas',
                    'spring outfit ideas',
                    'fall outfit ideas',
                    'jeans outfit',
                    'everyday outfit ideas',
                    'cute outfit ideas',
                    'minimalist outfits',
                    'chic outfit ideas',
                    'royal purple outfit',
                    'striped rugby shirt outfit',
                    'mixed pattern outfit',
                ],
            ],

            'outfit inspo' => [
                'primary' => [
                    'outfit inspo',
                    'outfit inspiration',
                    'fashion inspiration',
                ],
                'matching' => [
                    'luxury',
                    'elegant',
                    'satin',
                    'velvet',
                    'silk',
                    'sophisticated',
                    'camisole',
                    'cowl neck',
                    'tailoring',
                    'cashmere',
                ],
                'seo' => [
                    'old money outfits',
                    'old money aesthetic',
                    'elegant outfits',
                    'luxury outfits',
                    'fashionista outfits',
                    '2010s fashion',
                    'classy outfit inspiration',
                    'quiet luxury outfits',
                    'chic outfits for women',
                    'minimalist fashion',
                    'street style inspiration',
                    'purple red outfit',
                ],
            ],

            'wedding dresses' => [
                'primary' => [
                    'wedding dresses',
                    'wedding dress',
                    'bridal dresses',
                ],
                'matching' => [
                    'bridal',
                    'bride',
                    'wedding',
                    'lehenga',
                    'pishwas',
                    'nikah',
                    'nikkah',
                    'mehndi',
                    'walima',
                    'bridal gown',
                ],
                'seo' => [
                    'wedding gowns',
                    'Pakistani bridal dresses',
                    'bridal lehenga',
                    'luxury bridal dresses',
                    'modern wedding dresses',
                    'elegant wedding dresses',
                    'modest wedding dresses',
                    'traditional bridal dresses',
                    'winter wedding dresses',
                    'bridal outfit ideas',
                    'mehndi outfit ideas',
                    'nikah dress ideas',
                    'walima dresses',
                ],
            ],

            'casual outfits' => [
                'primary' => [
                    'casual outfits',
                    'casual outfit',
                    'casual fashion',
                ],
                'matching' => [
                    'casual',
                    'everyday',
                    'streetwear',
                    'relaxed outfit',
                    'weekend outfit',
                ],
                'seo' => [
                    'casual outfits for women',
                    'casual winter outfits',
                    'casual summer outfits',
                    'casual chic outfits',
                    'everyday outfits',
                    'casual jeans outfit',
                    'simple casual outfits',
                    'comfortable outfits',
                    'casual street style',
                    'smart casual outfits',
                    'casual fall outfits',
                ],
            ],

            'beach outfit' => [
                'primary' => [
                    'beach outfit',
                    'beach outfits',
                    'beachwear',
                ],
                'matching' => [
                    'beach',
                    'swimwear',
                    'resort wear',
                    'seaside',
                    'coastal outfit',
                    'tropical vacation',
                ],
                'seo' => [
                    'beach vacation outfits',
                    'summer beach outfits',
                    'beach outfits for women',
                    'beach dress ideas',
                    'resort outfits',
                    'tropical outfits',
                    'vacation outfit ideas',
                    'coastal fashion',
                    'modest beach outfits',
                ],
            ],

            'dresses' => [
                'primary' => [
                    'dress',
                    'dresses',
                    'midi dress',
                    'maxi dress',
                    'mini dress',
                ],
                'matching' => [
                    'shirt dress',
                    'sweater dress',
                    'evening gown',
                    'cocktail dress',
                    'sundress',
                    'wrap dress',
                    'bodycon dress',
                ],
                'seo' => [
                    'dresses for women',
                    'maxi dresses',
                    'midi dresses',
                    'elegant dresses',
                    'party dresses',
                    'summer dresses',
                    'winter dresses',
                    'casual dresses',
                    'modest dresses',
                    'satin dresses',
                    'velvet dresses',
                    'classy dresses',
                    'formal dresses',
                    'evening dresses',
                ],
            ],

            'heels' => [
                'primary' => [
                    'heels',
                    'heel',
                    'kitten heels',
                    'block heels',
                ],
                'matching' => [
                    'stiletto',
                    'stilettos',
                    'pumps',
                    'platform heels',
                    'high heels',
                    'slingback heels',
                ],
                'seo' => [
                    'heels outfit',
                    'heels for women',
                    'comfortable heels',
                    'black heels outfit',
                    'feather heels',
                    'bridal heels',
                    'elegant heels',
                    'kitten heels outfit',
                    'kitten heels with tights',
                    'block heels outfit',
                ],
            ],

            'concert outfit' => [
                'primary' => [
                    'concert outfit',
                    'concert outfits',
                    'concert outfit ideas',
                ],
                'matching' => [
                    'concert',
                    'music festival',
                    'festival outfit',
                    'festival fashion',
                ],
                'seo' => [
                    'country concert outfits',
                    'concert outfits for women',
                    'summer concert outfits',
                    'winter concert outfits',
                    'festival outfits',
                    'rock concert outfits',
                    'casual concert outfits',
                    'music festival outfits',
                ],
            ],

            'airport outfit' => [
                'primary' => [
                    'airport outfit',
                    'airport outfits',
                    'airport outfit ideas',
                ],
                'matching' => [
                    'airport',
                    'travel outfit',
                    'flight outfit',
                    'travel wear',
                    'airport fashion',
                ],
                'seo' => [
                    'winter airport outfits',
                    'summer airport outfits',
                    'comfortable travel outfits',
                    'airport outfits for women',
                    'classy airport outfits',
                    'long flight outfits',
                    'casual airport outfits',
                    'travel outfit ideas',
                ],
            ],

            'boots' => [
                'primary' => [
                    'boots',
                    'boot',
                    'ankle boots',
                    'winter boots',
                ],
                'matching' => [
                    'knee high boots',
                    'chelsea boots',
                    'cowboy boots',
                    'combat boots',
                    'riding boots',
                    'ankle boot',
                ],
                'seo' => [
                    'boots for women',
                    'ankle boots outfit',
                    'knee high boots outfit',
                    'chelsea boots outfit',
                    'winter boots outfit',
                    'black boots outfit',
                    'brown boots outfit',
                    'cowboy boots outfit',
                    'boots with jeans',
                    'boots with dresses',
                    'fall boots outfit',
                ],
            ],
            'handbags & purses' => [
                'primary' => [
                    'handbags',
                    'handbag',
                    'purses',
                    'purse',
                    'clutch bag',
                ],
                'matching' => [
                    'clutch',
                    'shoulder bag',
                    'crossbody bag',
                    'satchel',
                    'tote bag',
                    'saddle bag',
                    'evening bag',
                    'bag strap',
                ],
                'seo' => [
                    'handbags for women',
                    'luxury handbags',
                    'designer handbags',
                    'evening clutch bags',
                    'stylish handbags',
                    'crossbody bags for women',
                    'satchel bags aesthetic',
                    'suede handbags',
                    'minimalist handbags',
                    'handbag styling ideas',
                ],
            ],

            'winter outfits' => [
                'primary' => [
                    'winter outfits',
                    'winter outfit',
                    'winter fashion',
                ],
                'matching' => [
                    'quilted jacket',
                    'winter coat',
                    'wool coat',
                    'sweater',
                    'cardigan',
                    'knitwear',
                    'puffer jacket',
                    'sweater vest',
                    'turtleneck',
                    'winter layering',
                ],
                'seo' => [
                    'winter outfits for women',
                    'classy winter outfits',
                    'casual winter outfits',
                    'cozy winter outfits',
                    'winter layering outfits',
                    'quilted jacket outfit',
                    'winter street style',
                    'winter fashion trends',
                    'elegant winter outfits',
                    'minimalist winter outfits',
                ],
            ],

            'jewelry & accessories' => [
                'primary' => [
                    'jewelry',
                    'jewellery',
                    'fashion accessories',
                    'chic accessories',
                ],
                'matching' => [
                    'necklace',
                    'earrings',
                    'bracelet',
                    'bangles',
                    'bangle',
                    'rings',
                    'pendant',
                    'brooch',
                    'choker',
                    'statement jewelry',
                ],
                'seo' => [
                    'jewelry for women',
                    'minimalist jewelry',
                    'gold jewelry',
                    'bridal jewelry',
                    'statement necklaces',
                    'elegant accessories',
                    'necklace styling',
                    'jewelry styling ideas',
                    'everyday jewelry',
                    'luxury accessories',
                ],
            ],

            'summer outfits' => [
                'primary' => [
                    'summer outfits',
                    'summer outfit',
                    'summer fashion',
                ],
                'matching' => [
                    'linen',
                    'cotton dress',
                    'sundress',
                    'linen shirt',
                    'linen trousers',
                    'summer dress',
                    'sleeveless top',
                    'summer layering',
                ],
                'seo' => [
                    'summer outfits for women',
                    'casual summer outfits',
                    'classy summer outfits',
                    'cute summer outfits',
                    'linen outfits for women',
                    'summer fashion trends',
                    'minimalist summer outfits',
                    'elegant summer outfits',
                    'summer vacation outfits',
                    'modest summer outfits',
                ],
            ],

            'luxury fashion' => [
                'primary' => [
                    'luxury fashion',
                    'quiet luxury',
                    'luxury outfits',
                    'elegant outfits',
                ],
                'matching' => [
                    'camisole',
                    'cowl neck',
                    'tailoring',
                    'satin',
                    'velvet',
                    'silk',
                    'cashmere',
                    'evening wear',
                    'sophisticated',
                    'couture',
                ],
                'seo' => [
                    'quiet luxury outfits',
                    'old money aesthetic',
                    'luxury fashion trends',
                    'elegant fashion for women',
                    'luxury evening wear',
                    'classy outfits for women',
                    'satin outfit ideas',
                    'luxury minimalist fashion',
                    'timeless fashion',
                    'sophisticated outfits',
                ],
            ],
        ];

        $boards = SocialBoard::query()
            ->where('platform', 'pinterest')
            ->get();

        if ($boards->isEmpty()) {
            $this->command?->warn(
                'No Pinterest boards found. Sync boards first.'
            );

            return;
        }

        $created = 0;
        $existing = 0;
        $matchedBoards = 0;

        DB::transaction(function () use (
            $boards,
            $keywordBank,
            &$created,
            &$existing,
            &$matchedBoards
        ) {

            foreach ($boards as $board) {

                $boardName = mb_strtolower(
                    trim($board->name)
                );

                $groups = $keywordBank[$boardName] ?? null;

                if (!$groups) {
                    continue;
                }

                $matchedBoards++;

                foreach ($groups as $group => $keywords) {

                    foreach ($keywords as $keyword) {

                        $keyword = mb_strtolower(
                            trim($keyword)
                        );

                        $record = SocialKeyword::firstOrCreate(
                            [
                                'social_board_id' => $board->id,
                                'keyword' => $keyword,
                                'country' => 'GLOBAL',
                                'language' => 'en',
                            ],
                            [
                                'keyword_type' => match ($group) {
                                    'primary' => 'primary',
                                    'matching' => 'secondary',
                                    default => 'long_tail',
                                },

                                'search_volume' => null,
                                'trend_score' => null,
                                'growth_percentage' => null,
                                'competition' => null,

                                'season' => $this->detectSeason(
                                    $keyword
                                ),

                                'priority' => match ($group) {
                                    'primary' => 100,
                                    'matching' => 80,
                                    default => 90,
                                },

                                'use_for_matching' =>
                                in_array(
                                    $group,
                                    ['primary', 'matching'],
                                    true
                                ),

                                'use_for_seo' =>
                                in_array(
                                    $group,
                                    ['primary', 'seo'],
                                    true
                                ),

                                'is_active' => true,

                                'data_source' => null,
                                'source_url' => null,
                                'last_researched_at' => null,

                                'metadata' => [
                                    'seeded' => true,
                                    'keyword_group' => $group,
                                    'research_status' => 'unverified',
                                ],
                            ]
                        );

                        if ($record->wasRecentlyCreated) {
                            $created++;
                        } else {
                            $existing++;
                        }
                    }
                }
            }
        });

        $this->command?->info(
            'Pinterest keyword import completed.'
        );

        $this->command?->info(
            'Matched Boards: ' . $matchedBoards
        );

        $this->command?->info(
            'Created Keywords: ' . $created
        );

        $this->command?->info(
            'Existing Keywords: ' . $existing
        );

        $this->command?->info(
            'Total Keywords: ' . SocialKeyword::count()
        );
    }

    protected function detectSeason(string $keyword): string
    {
        return match (true) {
            str_contains($keyword, 'winter') => 'winter',
            str_contains($keyword, 'summer') => 'summer',
            str_contains($keyword, 'spring') => 'spring',
            str_contains($keyword, 'fall'),
            str_contains($keyword, 'autumn') => 'autumn',
            str_contains($keyword, 'eid') => 'eid',
            str_contains($keyword, 'christmas') => 'holiday',
            default => 'evergreen',
        };
    }
}
