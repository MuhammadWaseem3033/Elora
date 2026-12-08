<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_post_targets', function (Blueprint $table) {
            $table->id();

            // Relationships
            $table->foreignId('social_post_id')
                ->constrained('social_posts')
                ->cascadeOnDelete();

            $table->foreignId('social_account_id')
                ->constrained('social_accounts')
                ->restrictOnDelete();

            // Platform Information
            $table->string('platform', 50);
            $table->string('board_id')->nullable();
            $table->string('board_name')->nullable();

            // Platform-Specific Content
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->text('destination_url')->nullable();
            $table->json('hashtags')->nullable();

            // Publishing Status
            $table->string('status', 30)->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('processing_at')->nullable();

            // External Published Post
            $table->string('external_post_id')->nullable();
            $table->text('external_post_url')->nullable();

            // Retry Management
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('max_attempts')->default(3);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();

            // Duplicate Prevention
            $table->string('idempotency_key', 64)->unique();

            // Error Handling
            $table->string('error_code')->nullable();
            $table->text('last_error')->nullable();

            // Additional Platform Settings
            $table->json('metadata')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['status', 'scheduled_at']);
            $table->index(['status', 'next_retry_at']);
            $table->index(['platform', 'status']);
            $table->index(['social_account_id', 'board_id']);
            $table->index(['platform', 'external_post_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_post_targets');
    }
};
