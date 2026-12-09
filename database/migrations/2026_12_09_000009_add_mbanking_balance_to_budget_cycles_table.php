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
        Schema::table('budget_cycles', function (Blueprint $table): void {
            $table->unsignedBigInteger('mbanking_balance')->nullable()->after('total_budget');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('budget_cycles', function (Blueprint $table): void {
            $table->dropColumn('mbanking_balance');
        });
    }
};
