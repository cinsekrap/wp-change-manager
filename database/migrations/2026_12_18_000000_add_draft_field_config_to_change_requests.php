<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sections a content draft was written in, kept with the draft once its
 * page type's sections change. Until then it is empty and the draft uses the
 * page type's own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->json('draft_field_config')->nullable()->after('draft_fields');
        });
    }

    public function down(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropColumn('draft_field_config');
        });
    }
};
