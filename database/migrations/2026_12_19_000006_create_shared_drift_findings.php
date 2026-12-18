<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each difference between websites the drift check has seen, by its exact
 * wording, and the request it opened, if any. A difference opens a request
 * once; differences found on a group's first check are only recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_drift_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shared_page_id')->constrained()->cascadeOnDelete();
            $table->string('section');
            $table->char('fingerprint', 64);
            $table->foreignId('change_request_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['shared_page_id', 'section', 'fingerprint'], 'drift_finding_unique');
        });

        Schema::table('site_groups', function (Blueprint $table) {
            $table->timestamp('drift_checked_at')->nullable()->after('default_assignee_id');
        });
    }

    public function down(): void
    {
        Schema::table('site_groups', fn (Blueprint $table) => $table->dropColumn('drift_checked_at'));
        Schema::dropIfExists('shared_drift_findings');
    }
};
