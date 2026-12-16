<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('message_id')->unique();
            $table->string('recipient_masked', 32)->nullable();
            $table->string('message_type', 20)->default('text');
            $table->string('status', 20)->default('accepted');
            $table->unsignedSmallInteger('api_status')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->text('failure_description')->nullable();
            $table->timestamp('status_timestamp')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('whatsapp_message_status_events', function (Blueprint $table): void {
            $table->id();
            $table->string('message_id')->index();
            $table->string('status', 20);
            $table->string('failure_code', 64)->nullable();
            $table->text('failure_description')->nullable();
            $table->timestamp('status_timestamp')->nullable();
            $table->timestamps();
            $table->index(['message_id', 'status_timestamp']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_message_status_events');
        Schema::dropIfExists('whatsapp_messages');
    }
};
