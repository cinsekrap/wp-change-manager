<?php

namespace App\Services;

use App\Mail\ConnectorAlert;
use App\Models\ChangeRequestItemSite;
use App\Models\EmailLog;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Tells the super admins when something changes with a website's WordPress
 * connection, so misuse of a copied connection code is noticed in hours
 * rather than never: a code made or a website disconnected, calls from
 * somewhere new, and an unusual burst of changes reported as made.
 *
 * Each is written to the audit log too. The repeating ones are held to one
 * email an hour per website, keyed in the cache by scalar flags only.
 */
class ConnectorAlerts
{
    /** More results than this from one website in ten minutes is unusual. */
    public const BURST = 30;

    public function codeMade(Site $site, string $how, ?string $by): void
    {
        $this->send($site, 'connection code made', "{$how}".($by ? " by {$by}" : '').'. Any older code for this website has stopped working.');
    }

    public function disconnected(Site $site, ?string $by): void
    {
        $this->send($site, 'disconnected', 'Its WordPress was disconnected'.($by ? " by {$by}" : '').'. The plugin there can no longer fetch changes.');
    }

    /** Every call from a website: flags a new address once its first is known. */
    public function seenFrom(Site $site, string $ip): void
    {
        if ($ip === '' || $site->plugin_last_ip === $ip) {
            return;
        }
        $previous = $site->plugin_last_ip;
        $site->forceFill(['plugin_last_ip' => $ip])->saveQuietly();

        if ($previous !== null && Cache::add("connector-alert:location:{$site->id}", 1, now()->addHour())) {
            $this->send($site, 'used from a new address',
                "Its WordPress plugin called ACME Change from {$ip}, not {$previous} as before. That's expected if the website moved hosting. If it didn't, its connection code may have been copied: make a new one.");
        }
    }

    public function checkBurst(Site $site): void
    {
        $recent = ChangeRequestItemSite::where('site_id', $site->id)->where('updated_at', '>=', now()->subMinutes(10))->count();

        if ($recent > self::BURST && Cache::add("connector-alert:burst:{$site->id}", 1, now()->addHour())) {
            $this->send($site, 'reporting a lot of changes',
                "{$recent} changes were reported made, skipped or by hand from this website in the last ten minutes. Check they were really made there.");
        }
    }

    private function send(Site $site, string $event, string $detail): void
    {
        AuditService::log(action: 'updated', model: $site, description: "WordPress connection for {$site->name}: {$event}. {$detail}");

        foreach (User::where('role', User::ROLE_SUPER_ADMIN)->whereNotNull('email')->pluck('email') as $email) {
            EmailLog::dispatch($email, new ConnectorAlert($site, $event, $detail));
        }
    }
}
