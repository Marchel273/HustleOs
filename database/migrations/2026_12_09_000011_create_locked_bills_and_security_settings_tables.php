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
        Schema::create('locked_bills', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('amount');
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('security_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('pin_enabled')->default(false);
            $table->string('pin_hash')->nullable();
            $table->timestamp('pin_updated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_settings');
        Schema::dropIfExists('locked_bills');
    }
};
