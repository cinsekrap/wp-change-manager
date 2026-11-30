<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\SiteHealthService;

class SiteHealthController extends Controller
{
    public function show(Site $site, SiteHealthService $health)
    {
        $site->load('latestHealthCheck');

        $checks = $site->healthChecks()
            ->where('checked_at', '>=', now()->subDays(SiteHealthService::KEEP_DAYS))
            ->orderBy('checked_at')
            ->orderBy('id')
            ->get();

        return view('admin.sites.health', [
            'site' => $site,
            'failures' => $health->currentFailures($site),
            'spells' => SiteHealthService::spells($checks),
            'checkCount' => $checks->count(),
            'recent' => $checks->reverse()->take(10)->values(),
        ]);
    }

    /** "Check now": the full check, run while the admin waits. */
    public function check(Site $site, SiteHealthService $health)
    {
        // Twenty pages at fifteen seconds each, five at a time, can outlast
        // a default 30-second limit when a site is timing out.
        @set_time_limit(150);

        $site->load('latestHealthCheck');
        $check = $health->fullCheck($site);
        $failed = count($check->failures ?? []);

        $message = "Checked {$check->pages_checked} ".str('page')->plural($check->pages_checked).' on '.$site->name.': '
            .($failed === 0 ? 'all loaded.' : "{$failed} failed.");

        return redirect()->route('admin.sites.health', $site)->with($failed === 0 ? 'success' : 'error', $message);
    }
}
