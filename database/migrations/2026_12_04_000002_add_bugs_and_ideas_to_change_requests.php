<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bug reports and ideas: what the person told us, and for one closed as a
 * duplicate, the request it duplicates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->json('issue_details')->nullable()->after('content_brief');
            $table->foreignId('duplicate_of_id')->nullable()->after('issue_details')
                ->constrained('change_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_id');
            $table->dropColumn('issue_details');
        });
    }
};
