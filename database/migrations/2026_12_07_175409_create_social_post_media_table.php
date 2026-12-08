<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_post_media', function (Blueprint $table) {
            $table->id();

            // Related Social Post
            $table->foreignId('social_post_id')
                ->constrained('social_posts')
                ->cascadeOnDelete();

            // Media Information
            $table->string('media_type', 30)->default('image');
            $table->string('platform', 50)->nullable();
            $table->string('disk', 50)->default('public_uploads');
            $table->text('file_path');
            $table->string('mime_type', 100)->nullable();

            // SEO & Accessibility
            $table->text('alt_text')->nullable();

            // Media Dimensions
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();

            // Video Duration in Seconds
            $table->decimal('duration', 10, 2)->nullable();

            // Media Configuration
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);

            // Additional Information
            $table->json('metadata')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['social_post_id', 'platform']);
            $table->index(['social_post_id', 'sort_order']);
            $table->index('media_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_post_media');
    }
};
