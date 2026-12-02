<?php

namespace App\Console\Commands;

use App\Services\UpdateService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneUpdateBackups extends Command
{
    // A literal, not UpdateService::BACKUPS_KEPT. The in-app updater loads every
    // command to run migrations, inside the request still running the previous
    // version's UpdateService, which may not have the constant: the Error that
    // left 2.5.0's migrations unrun.
    protected $signature = 'backups:prune {--keep=10 : How many of the newest backups to keep}';

    protected $description = 'Delete pre-update backups older than the newest few';

    public function handle(UpdateService $updates): int
    {
        $keep = max(1, (int) $this->option('keep'));
        $deleted = $updates->pruneBackups($keep);

        $message = 'Deleted '.count($deleted)." update backup(s), keeping the newest {$keep}."
            .($deleted ? ' Removed: '.implode(', ', $deleted) : '');
        $this->info($message);

        if ($deleted) {
            Log::info($message);
        }

        return self::SUCCESS;
    }
}
