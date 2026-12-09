<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_board_mappings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('social_board_id')
                ->constrained('social_boards')
                ->cascadeOnDelete();

            $table->morphs(
                'mappable',
                'sbm_mappable_idx'
            );

            $table->unsignedInteger('priority')
                ->default(0);

            $table->boolean('is_active')
                ->default(true);

            $table->timestamps();

            $table->unique(
                [
                    'social_board_id',
                    'mappable_type',
                    'mappable_id',
                ],
                'sbm_board_category_unique'
            );

            $table->index(
                ['is_active', 'priority'],
                'sbm_active_priority_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_board_mappings');
    }
};