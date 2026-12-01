<?php

namespace App\Models\Concerns;

/**
 * Times kept to the microsecond. A request's history merges notes, status
 * changes, emails and approval decisions, and one click often writes several
 * of them in the same second; to the second they tie, and the history could
 * not tell which came first.
 */
trait TimestampsToTheMicrosecond
{
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }
}
