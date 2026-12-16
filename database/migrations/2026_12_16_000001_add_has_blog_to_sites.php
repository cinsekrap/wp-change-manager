<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a site has a blog. Only then does the wizard offer "Submit a blog
 * post". A sitemap can't say: WordPress often puts posts at the top level, where
 * they look like ordinary pages. Off for every site to begin with; admins tick
 * the sites that have one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('has_blog')->default(false)->after('has_content_designer');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('has_blog');
        });
    }
};
