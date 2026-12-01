<?php

namespace App\Console\Commands;

use App\Services\UpdateService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneUpdateBackups extends Command
{
    protected $signature = 'backups:prune {--keep='.UpdateService::BACKUPS_KEPT.' : How many of the newest backups to keep}';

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
