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
        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cycle_id')->constrained('budget_cycles')->cascadeOnDelete();
            $table->enum('type', ['expense', 'income', 'wishlist']);
            $table->unsignedBigInteger('amount');
            $table->string('note');
            $table->timestamp('unlock_at')->nullable();
            $table->boolean('is_purchased')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
