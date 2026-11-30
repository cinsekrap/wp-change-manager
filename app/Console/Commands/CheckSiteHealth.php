<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Models\SiteHealthCheck;
use App\Services\SiteHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckSiteHealth extends Command
{
    protected $signature = 'sites:health-check {--site= : Check one site now (its ID or domain), whenever it was last checked}';

    protected $description = 'Check that each site\'s pages load: a full check once a day, and failed pages again every hour until they load';

    /**
     * Stop starting new checks after this long. Shared hosting limits how long
     * a cron run may take; sites not reached are picked up on the next run.
     */
    public const RUN_BUDGET_SECONDS = 180;

    public function handle(SiteHealthService $health): int
    {
        if ($this->option('site') !== null) {
            return $this->checkOne($health, (string) $this->option('site'));
        }

        $startedAt = microtime(true);
        $outOfTime = fn () => microtime(true) - $startedAt > self::RUN_BUDGET_SECONDS;

        // The daily sweep: every active site not fully checked in the last day.
        $due = Site::active()
            ->where(fn ($q) => $q
                ->whereNull('health_full_checked_at')
                ->orWhere('health_full_checked_at', '<=', now()->subHours(SiteHealthService::FULL_CHECK_AFTER_HOURS)))
            ->orderBy('health_full_checked_at')
            ->orderBy('id')
            ->get();

        // Sites in trouble get their failed pages looked at again each hour.
        // A site also due its full check gets that instead, which includes them.
        $recheck = Site::active()
            ->unhealthy()
            ->where('health_checked_at', '<=', now()->subMinutes(SiteHealthService::RECHECK_AFTER_MINUTES))
            ->whereNotIn('id', $due->modelKeys())
            ->with('latestHealthCheck')
            ->orderBy('health_checked_at')
            ->get();

        $full = $rechecked = 0;

        // Re-checks first: they are short, and they are what clears a site
        // soon after its fix.
        foreach ($recheck as $site) {
            if ($outOfTime()) {
                break;
            }
            $this->report($site, $health->recheck($site));
            $rechecked++;
        }

        foreach ($due as $site) {
            if ($outOfTime()) {
                break;
            }
            $site->load('latestHealthCheck');
            $this->report($site, $health->fullCheck($site));
            $full++;
        }

        $pruned = SiteHealthCheck::where('checked_at', '<', now()->subDays(SiteHealthService::KEEP_DAYS))->delete();

        $message = "{$full} full check(s), {$rechecked} re-check(s); pruned {$pruned} old check(s).";
        $this->info($message);
        Log::info("sites:health-check - {$message}");

        return self::SUCCESS;
    }

    private function checkOne(SiteHealthService $health, string $which): int
    {
        $site = Site::where('id', ctype_digit($which) ? (int) $which : 0)
            ->orWhere('domain', $which)
            ->first();

        if (! $site) {
            $this->error("No site with ID or domain \"{$which}\".");

            return self::FAILURE;
        }

        $this->report($site, $health->fullCheck($site));

        return self::SUCCESS;
    }

    private function report(Site $site, SiteHealthCheck $check): void
    {
        $failed = count($check->failures ?? []);
        $this->line("{$site->name}: {$check->pages_checked} page(s) checked, {$failed} failed - {$site->healthLabel()}");

        foreach ($check->failures ?? [] as $failure) {
            $this->line("  {$failure['url']}: {$failure['reason']}");
        }
    }
}
