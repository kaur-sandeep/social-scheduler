<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('online_review_trackings')) {
            Schema::create('online_review_trackings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('project_id')->constrained()->cascadeOnDelete();
                $table->string('account_type', 32);
                $table->unsignedInteger('initial_total_reviews');
                $table->timestamps();
                $table->unique(['project_id', 'account_type'], 'online_reviews_project_account_unique');
            });
        } elseif (! Schema::hasIndex('online_review_trackings', ['project_id', 'account_type'], 'unique')) {
            Schema::table('online_review_trackings', fn (Blueprint $table) => $table->unique(['project_id', 'account_type'], 'online_reviews_project_account_unique'));
        }

        if (! Schema::hasTable('online_review_tracking_days')) {
            Schema::create('online_review_tracking_days', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('online_review_tracking_id')->constrained('online_review_trackings')->cascadeOnDelete();
                $table->date('report_date');
                $table->unsignedInteger('reviews_added');
                $table->timestamps();
                $table->unique(['online_review_tracking_id', 'report_date'], 'review_days_tracking_date_unique');
                $table->index(['report_date', 'online_review_tracking_id'], 'review_days_date_tracking_idx');
            });
        } else {
            if (! Schema::hasIndex('online_review_tracking_days', ['online_review_tracking_id', 'report_date'], 'unique')) {
                Schema::table('online_review_tracking_days', fn (Blueprint $table) => $table->unique(['online_review_tracking_id', 'report_date'], 'review_days_tracking_date_unique'));
            }
            if (! Schema::hasIndex('online_review_tracking_days', ['report_date', 'online_review_tracking_id'], 'index')) {
                Schema::table('online_review_tracking_days', fn (Blueprint $table) => $table->index(['report_date', 'online_review_tracking_id'], 'review_days_date_tracking_idx'));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('online_review_tracking_days');
        Schema::dropIfExists('online_review_trackings');
    }
};
