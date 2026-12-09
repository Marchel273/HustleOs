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
        Schema::create('freelance_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('external_id', 191)->unique();
            $table->string('source');
            $table->string('title', 500);
            $table->text('url');
            $table->string('tags', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->enum('status', ['new', 'applied', 'interview', 'deal', 'ignored'])->default('new');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('freelance_jobs');
    }
};
