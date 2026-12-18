<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each website's plugin last said about itself (its version, automatic
 * updates, and whether editors can edit each type of page), for the
 * WordPress setup checklist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->json('connector_status')->nullable()->after('plugin_seen_at');
            $table->timestamp('connector_status_at')->nullable()->after('connector_status');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['connector_status', 'connector_status_at']);
        });
    }
};
