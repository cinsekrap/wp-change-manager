<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A difference between websites in a shared section that someone has said
 * is intended. Kept against the exact wording, so it shows again if any of
 * the websites' wording changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_drift_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shared_page_id')->constrained()->cascadeOnDelete();
            $table->string('section');
            $table->char('fingerprint', 64);
            $table->foreignId('marked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['shared_page_id', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_drift_exceptions');
    }
};
