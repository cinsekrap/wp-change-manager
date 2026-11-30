<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which kind of request a check question is asked on. The existing questions
     * were written for change requests ("has this been approved / spell-checked?"),
     * so they default to that and stop appearing on new content.
     */
    public function up(): void
    {
        Schema::table('check_questions', function (Blueprint $table) {
            $table->string('applies_to', 10)->default('change');
        });
    }

    public function down(): void
    {
        Schema::table('check_questions', function (Blueprint $table) {
            $table->dropColumn('applies_to');
        });
    }
};
