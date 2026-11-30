<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('google_analytics_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('status', 32)->default('connected');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'email']);
        });

        Schema::create('google_analytics_properties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('google_analytics_account_id')->constrained('google_analytics_accounts')->cascadeOnDelete();
            $table->string('property_id', 32)->unique();
            $table->string('name');
            $table->string('account_name')->nullable();
            $table->string('website_url')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 32)->default('available');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_analytics_properties');
        Schema::dropIfExists('google_analytics_accounts');
    }
};
