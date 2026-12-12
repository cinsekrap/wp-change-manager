<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a site has a content designer to write its new content. Without one,
 * "Something new" becomes a new page whose copy the requester writes, sent as
 * a change request. Off for every site to begin with: admins tick the sites
 * that have one (the 3.1.0 notes say so).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('has_content_designer')->default(false)->after('requires_approval');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('has_content_designer');
        });
    }
};
