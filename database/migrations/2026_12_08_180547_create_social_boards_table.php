<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_boards', function (Blueprint $table) {
            $table->id();

            $table->foreignId('social_account_id')
                ->constrained('social_accounts')
                ->cascadeOnDelete();

            $table->string('platform', 50)->default('pinterest');

            $table->string('board_id');

            $table->string('name');

            $table->text('description')->nullable();

            $table->text('board_url')->nullable();

            $table->text('cover_image')->nullable();

            $table->string('privacy', 30)->nullable();

            $table->unsignedBigInteger('pin_count')->default(0);

            $table->unsignedBigInteger('follower_count')->default(0);

            $table->boolean('is_active')->default(true);

            $table->timestamp('last_synced_at')->nullable();

            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->unique(
                ['social_account_id', 'board_id'],
                'sb_account_board_unique'
            );

            $table->index(
                ['platform', 'is_active'],
                'sb_platform_active_idx'
            );

            $table->index(
                'last_synced_at',
                'sb_last_synced_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_boards');
    }
};