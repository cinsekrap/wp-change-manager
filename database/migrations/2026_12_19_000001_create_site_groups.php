<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site groups: websites that carry the same content (Needs, for now), with
 * local variations. A shared need links each site's copy of it, since the
 * same need can have a different address on each site.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // The content type the group shares. Needs only, for now.
            $table->string('shared_cpt_slug', 100)->default('needs');
            // Sections of that type each website keeps its own version of.
            $table->json('local_sections')->nullable();
            // Who approves changes to shared content, in place of each site's
            // own approvers. Same shape as sites.default_approvers.
            $table->json('default_approvers')->nullable();
            $table->foreignId('default_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->foreignId('site_group_id')->nullable()->after('id')->constrained('site_groups')->nullOnDelete();
        });

        Schema::create('shared_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_group_id')->constrained('site_groups')->cascadeOnDelete();
            $table->string('title', 512);
            $table->timestamps();
        });

        // One row per website that has the shared page. Kept by address, not
        // by page list row, so a page list refresh can't break the link.
        Schema::create('shared_page_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shared_page_id')->constrained('shared_pages')->cascadeOnDelete();
            $table->foreignId('site_id')->constrained('sites')->cascadeOnDelete();
            $table->string('path', 1024);
            // How it was linked: by the same address, or by someone.
            $table->string('matched_by', 20)->default('address');
            $table->timestamps();

            $table->unique(['shared_page_id', 'site_id']);
            $table->index(['site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_page_links');
        Schema::dropIfExists('shared_pages');
        Schema::table('sites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('site_group_id');
        });
        Schema::dropIfExists('site_groups');
    }
};
