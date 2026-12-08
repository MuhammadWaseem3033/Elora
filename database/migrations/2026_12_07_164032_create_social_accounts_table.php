<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();

            // Account Information
            $table->string('platform', 50);
            $table->string('account_id');
            $table->string('account_name');
            $table->string('username')->nullable();
            $table->text('profile_image')->nullable();
            $table->text('profile_url')->nullable();

            // OAuth Credentials
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('refresh_token_expires_at')->nullable();
            $table->json('scopes')->nullable();

            // Account Status
            $table->boolean('is_active')->default(true);
            $table->string('status', 30)->default('connected');
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();

            // Additional Platform Information
            $table->json('metadata')->nullable();
            $table->text('last_error')->nullable();

            $table->timestamps();

            // Indexes
            $table->unique(['platform', 'account_id']);
            $table->index(['platform', 'is_active']);
            $table->index('status');
            $table->index('token_expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
