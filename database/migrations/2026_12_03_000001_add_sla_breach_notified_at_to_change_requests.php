<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the requester was told their request had passed its SLA while it
     * waited for approval, so they are told once rather than every hour.
     */
    public function up(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->timestamp('sla_breach_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropColumn('sla_breach_notified_at');
        });
    }
};
