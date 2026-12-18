<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A change to a shared need is made on every website in the group that has
 * it. Each of those websites is an extra row here, with its own address for
 * the need and when the team made the change there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('change_request_sites', function (Blueprint $table) {
            $table->string('page_url', 2048)->nullable()->after('site_id');
            $table->timestamp('applied_at')->nullable()->after('published_title');
            $table->foreignId('applied_by')->nullable()->after('applied_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('change_requests', function (Blueprint $table) {
            $table->timestamp('applied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('change_request_sites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('applied_by');
            $table->dropColumn(['page_url', 'applied_at']);
        });
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropColumn('applied_at');
        });
    }
};
