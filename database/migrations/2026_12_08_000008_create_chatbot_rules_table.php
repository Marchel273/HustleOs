<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('chatbot_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->enum('trigger_type', ['keyword', 'afk', 'all'])->default('keyword');
            $table->string('keywords', 500)->nullable();
            $table->text('reply_text');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('hit_count')->default(0);
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chatbot_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('bot_enabled')->default(false);
            $table->boolean('afk_mode')->default(false);
            $table->boolean('ignore_groups')->default(true);
            $table->unsignedInteger('cooldown_minutes')->default(60);
            $table->timestamps();
        });

        Schema::table('reply_queues', function (Blueprint $table): void {
            $table->timestamp('auto_replied_at')->nullable()->after('is_replied');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reply_queues', function (Blueprint $table): void {
            $table->dropColumn('auto_replied_at');
        });

        Schema::dropIfExists('chatbot_settings');
        Schema::dropIfExists('chatbot_rules');
    }
};
