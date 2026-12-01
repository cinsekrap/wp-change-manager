<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Everything a request's history is built from, timed to the microsecond so
 * that entries written in the same second still sort in the order they
 * happened. Existing times keep their whole seconds.
 */
return new class extends Migration
{
    private const TABLES = ['change_request_notes', 'change_request_status_log', 'email_logs', 'audit_logs'];

    public function up(): void
    {
        $this->precision(6);
    }

    public function down(): void
    {
        $this->precision(0);
    }

    private function precision(int $precision): void
    {
        // SQLite stores times as text and keeps whatever it is given.
        if (!in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) use ($precision) {
                $table->timestamp('created_at', $precision)->nullable()->change();
                $table->timestamp('updated_at', $precision)->nullable()->change();
            });
        }
    }
};
