<?php

use App\Support\ThemeContentTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every content type the websites' theme defines, with the sections people can
 * ask to change, replacing sections set up by hand. Content drafts already
 * written into the old sections keep them as their own version. Types the
 * theme doesn't define are left alone.
 *
 * A new install has no types yet; its seeder sets these up instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('cpt_types')->exists()) {
            return;
        }

        ThemeContentTypes::apply();
    }

    public function down(): void
    {
        // The sections it replaced aren't kept, so there is nothing to put back.
    }
};
