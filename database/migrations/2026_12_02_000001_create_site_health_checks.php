<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily checks that each site's pages still load. One row per run per
     * site; the site itself carries where it stands now, so the lists and the
     * dashboard don't have to work it out from the history.
     */
    public function up(): void
    {
        Schema::create('site_health_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->timestamp('checked_at');
            $table->unsignedInteger('pages_checked')->default(0);
            $table->json('failures')->nullable();
            $table->json('warnings')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('status', 16);

            $table->index(['site_id', 'checked_at']);
            $table->index('checked_at');
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->string('health_status', 16)->nullable();
            $table->timestamp('health_checked_at')->nullable();
            $table->timestamp('health_full_checked_at')->nullable();
            $table->timestamp('health_problem_since')->nullable();
            $table->timestamp('ssl_expires_at')->nullable();
        });

        // When each page was last looked at, so each day's sample moves on to
        // the pages checked least recently.
        Schema::table('sitemap_pages', function (Blueprint $table) {
            $table->timestamp('health_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sitemap_pages', function (Blueprint $table) {
            $table->dropColumn('health_checked_at');
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['health_status', 'health_checked_at', 'health_full_checked_at', 'health_problem_since', 'ssl_expires_at']);
        });

        Schema::dropIfExists('site_health_checks');
    }
};
