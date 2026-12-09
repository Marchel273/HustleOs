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
        Schema::create('freelance_radar_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('target_keywords', 500)->nullable();
            $table->string('blocked_keywords', 500)->nullable();
            $table->boolean('whatsapp_alerts_enabled')->default(false);
            $table->string('alert_phone_number', 32)->nullable();
            $table->unsignedTinyInteger('only_fresh_under_hours')->default(2);
            $table->unsignedTinyInteger('min_match_score')->default(1);
            $table->unsignedTinyInteger('follow_up_after_days')->default(3);
            $table->timestamp('last_alert_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::table('freelance_jobs', function (Blueprint $table): void {
            $table->timestamp('wa_alerted_at')->nullable()->after('status');
            $table->timestamp('applied_at')->nullable()->after('wa_alerted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('freelance_jobs', function (Blueprint $table): void {
            $table->dropColumn(['wa_alerted_at', 'applied_at']);
        });

        Schema::dropIfExists('freelance_radar_settings');
    }
};
