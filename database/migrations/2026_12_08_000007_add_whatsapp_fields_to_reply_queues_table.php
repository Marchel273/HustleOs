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
        Schema::table('reply_queues', function (Blueprint $table): void {
            $table->string('phone_number', 32)->nullable()->after('platform');
            $table->string('last_message', 500)->nullable()->after('phone_number');
            $table->string('external_chat_id', 191)->nullable()->index()->after('last_message');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reply_queues', function (Blueprint $table): void {
            $table->dropIndex(['external_chat_id']);
            $table->dropColumn(['phone_number', 'last_message', 'external_chat_id']);
        });
    }
};
