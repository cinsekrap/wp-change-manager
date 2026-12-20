<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where each website's plugin last called from, so a call from somewhere new
 * can be flagged: a copied connection code used from another server.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('plugin_last_ip', 45)->nullable()->after('plugin_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn('plugin_last_ip'));
    }
};
