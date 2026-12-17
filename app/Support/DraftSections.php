<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A content draft is written into its page type's sections. When those
 * sections change, drafts already holding copy keep the version they were
 * written in, so they open exactly as before. The page type itself shows only
 * its current sections. A draft with nothing in it yet uses the new ones.
 */
class DraftSections
{
    /**
     * Give each draft of these kinds that holds copy, and has no version of
     * its own yet, these sections.
     */
    public static function keepFor(array $kinds, array $sections): void
    {
        if (! $kinds || ! $sections) {
            return;
        }

        $encoded = json_encode($sections);

        DB::table('change_requests')
            ->whereIn('content_type', $kinds)
            ->whereNotNull('draft_fields')
            ->whereNull('draft_field_config')
            ->select(['id', 'draft_fields'])
            ->chunkById(200, function ($rows) use ($encoded) {
                foreach ($rows as $row) {
                    if (self::holdsCopy(json_decode($row->draft_fields, true))) {
                        DB::table('change_requests')->where('id', $row->id)->update(['draft_field_config' => $encoded]);
                    }
                }
            });
    }

    public static function holdsCopy(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $part) {
                if (self::holdsCopy($part)) {
                    return true;
                }
            }

            return false;
        }

        return is_string($value) ? trim($value) !== '' : $value !== null;
    }
}
