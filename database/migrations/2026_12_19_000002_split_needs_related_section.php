<?php

use App\Support\ThemeContentTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Needs' "Related services, events and guides" becomes the five links the
 * theme actually keeps: self-help guides, events, related needs, services that
 * can help and areas covered. A site group shares some and not others, so
 * they have to be separate. Only Needs changes; drafts keep their sections.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('cpt_types')->where('slug', 'needs')->exists()) {
            return;
        }

        ThemeContentTypes::apply(['needs']);
    }

    public function down(): void
    {
        // The section it replaced isn't kept, so there is nothing to put back.
    }
};
