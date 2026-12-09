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
        Schema::create('reply_queues', function (Blueprint $table): void {
            $table->id();
            $table->string('contact_name');
            $table->string('platform')->default('WhatsApp');
            $table->enum('priority', ['normal', 'client'])->default('normal');
            $table->boolean('is_replied')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reply_queues');
    }
};
