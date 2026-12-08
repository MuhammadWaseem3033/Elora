<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_publishing_logs', function (Blueprint $table) {
            $table->id();

            // Relationship
            $table->foreignId('social_post_target_id')
                ->nullable()
                ->constrained('social_post_targets')
                ->nullOnDelete();

            // Platform Information
            $table->string('platform', 50);

            // Publishing Action
            $table->string('action', 50)->default('publish');
            $table->string('status', 30)->default('processing');
            $table->unsignedInteger('attempt_number')->default(1);

            // API Request Information
            $table->string('request_method', 10)->nullable();
            $table->text('request_endpoint')->nullable();
            $table->json('request_payload')->nullable();

            // API Response Information
            $table->json('response_payload')->nullable();
            $table->unsignedSmallInteger('http_status_code')->nullable();

            // Error Handling
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            // Performance Tracking
            $table->unsignedBigInteger('execution_time_ms')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            // Additional Information
            $table->json('metadata')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['platform', 'status'], 'spl_platform_status_idx');

            $table->index(
                ['social_post_target_id', 'attempt_number'],
                'spl_target_attempt_idx'
            );

            $table->index(['action', 'status'], 'spl_action_status_idx');

            $table->index(['status', 'created_at'], 'spl_status_created_idx');

            $table->index('http_status_code', 'spl_http_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_publishing_logs');
    }
};
