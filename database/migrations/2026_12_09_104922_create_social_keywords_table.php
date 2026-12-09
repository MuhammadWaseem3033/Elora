<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_keywords', function (Blueprint $table) {

            $table->id();

            $table->foreignId('social_board_id')
                ->constrained('social_boards')
                ->cascadeOnDelete();

            $table->string('keyword', 191);

            $table->string('keyword_type', 30)
                ->default('primary');

            $table->string('country', 10)
                ->default('GLOBAL');

            $table->string('language', 10)
                ->default('en');

            $table->unsignedBigInteger('search_volume')
                ->nullable();

            $table->unsignedTinyInteger('trend_score')
                ->nullable();

            $table->decimal('growth_percentage', 10, 2)
                ->nullable();

            $table->string('competition', 30)
                ->nullable();

            $table->string('season', 30)
                ->default('evergreen');

            $table->unsignedInteger('priority')
                ->default(100);

            $table->boolean('use_for_matching')
                ->default(false);

            $table->boolean('use_for_seo')
                ->default(true);

            $table->boolean('is_active')
                ->default(true);

            $table->string('data_source')
                ->nullable();

            $table->text('source_url')
                ->nullable();

            $table->timestamp('last_researched_at')
                ->nullable();

            $table->json('metadata')
                ->nullable();

            $table->timestamps();

            $table->unique(
                [
                    'social_board_id',
                    'keyword',
                    'country',
                    'language',
                ],
                'sk_board_keyword_country_unique'
            );

            $table->index(
                ['is_active', 'priority'],
                'sk_active_priority_idx'
            );

            $table->index(
                ['country', 'search_volume'],
                'sk_country_volume_idx'
            );

            $table->index(
                'last_researched_at',
                'sk_researched_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_keywords');
    }
};
