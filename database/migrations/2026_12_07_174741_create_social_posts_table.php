<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();

            // Content Source
            $table->nullableMorphs('source');

            // Post Information
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('destination_url')->nullable();
            $table->json('hashtags')->nullable();
            $table->json('keywords')->nullable();

            // Post Configuration
            $table->string('post_type', 30)->default('image');
            $table->string('status', 30)->default('draft');
            $table->boolean('is_automated')->default(false);

            // Publishing Schedule
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();

            // User Tracking
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Additional Information
            $table->json('metadata')->nullable();
            $table->text('last_error')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['status', 'scheduled_at']);
            $table->index('published_at');
            $table->index('is_automated');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
    }
};
