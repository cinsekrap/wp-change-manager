<?php

namespace App\Services;

use App\Models\Site;
use App\Models\SiteHealthCheck;
use App\Models\SitemapPage;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Checks that a site's pages still load. A WordPress fatal error often breaks
 * only some templates (single news articles, say) while the homepage is fine,
 * so each check covers a spread of page types, not just the front page.
 *
 * A page that fails once makes the site "Problem"; the same page failing on a
 * later check makes it "Failing". Failed pages are re-checked until they load,
 * and a check where everything loads puts the site back to OK.
 */
class SiteHealthService
{
    /** Plain and generic: some firewalls block anything that looks like a scraper. */
    public const USER_AGENT = 'ACME Change site check';

    public const TIMEOUT_SECONDS = 15;
    public const CONCURRENCY = 5;
    public const MAX_REDIRECTS = 5;

    /** The daily sample: a few pages of each type, and no more than this in all. */
    public const PAGES_PER_TYPE = 3;
    public const MAX_PAGES = 20;

    /** A little under a day, so the first run each morning picks every site up. */
    public const FULL_CHECK_AFTER_HOURS = 23;

    /** Failed pages are looked at again on the next hourly run, not the same one. */
    public const RECHECK_AFTER_MINUTES = 55;

    public const KEEP_DAYS = 90;

    /** The checks run in UK working hours, so their times are shown in UK time. */
    public const TIMEZONE = 'Europe/London';

    /** Text WordPress shows instead of the page when something has gone wrong. */
    private const FAILURE_MARKERS = [
        'There has been a critical error on this website' => 'Shows the WordPress "critical error" message',
        'The site is experiencing technical difficulties' => 'Shows the WordPress "technical difficulties" message',
        'Error establishing a database connection' => 'Shows "Error establishing a database connection"',
        'Briefly unavailable for scheduled maintenance' => 'Stuck in WordPress maintenance mode',
    ];

    public function __construct(private CertificateInspector $certificates) {}

    /**
     * The daily check: the homepage, any page failing now, and a rotating
     * sample of the sitemap.
     */
    public function fullCheck(Site $site): SiteHealthCheck
    {
        $started = hrtime(true);
        $now = now();

        $pages = $this->pagesForFullCheck($site);
        ['failures' => $failures, 'missing' => $missing] = $this->probePages($pages, self::homepageUrl($site));

        $sampled = array_filter(array_column($pages, 'id'));
        if ($sampled !== []) {
            SitemapPage::whereIn('id', $sampled)->update(['health_checked_at' => $now]);
        }

        $sslExpiresAt = $this->certificates->expiresAt($site->domain);
        $warnings = $missing;
        if ($sslExpiresAt !== null && $sslExpiresAt->lte($now->copy()->addDays(Site::SSL_WARNING_DAYS))) {
            $warnings[] = [
                'type' => 'ssl',
                'message' => ($sslExpiresAt->isPast() ? 'SSL certificate expired on ' : 'SSL certificate expires on ')
                    .$sslExpiresAt->copy()->timezone(self::TIMEZONE)->format('j M Y'),
            ];
        }

        return $this->record($site, SiteHealthCheck::KIND_FULL, $now, $started, count($pages), $failures, $warnings, [
            'health_full_checked_at' => $now,
            'ssl_expires_at' => $sslExpiresAt,
        ]);
    }

    /**
     * The hourly follow-up for a site in trouble: only the pages that failed
     * last time, so it is quick and clears the site soon after a fix.
     */
    public function recheck(Site $site): SiteHealthCheck
    {
        $failing = $this->currentFailures($site);

        if ($failing->isEmpty()) {
            return $this->fullCheck($site);
        }

        $started = hrtime(true);
        $now = now();

        $pages = $failing->map(fn (array $f) => ['url' => $f['url'], 'title' => $f['title'] ?? null, 'id' => null])->values()->all();

        ['failures' => $failures, 'missing' => $missing] = $this->probePages($pages, self::homepageUrl($site));

        return $this->record($site, SiteHealthCheck::KIND_RECHECK, $now, $started, count($pages), $failures, $missing);
    }

    /**
     * Homepage first, then whatever is failing now (so the day's sample can't
     * quietly skip the broken page and clear the site), then up to a few pages
     * of each type, least recently checked first.
     *
     * @return array<int, array{url: string, title: ?string, id: ?int}>
     */
    public function pagesForFullCheck(Site $site): array
    {
        $pages = [];
        $add = function (string $url, ?string $title, ?int $id = null) use (&$pages): void {
            $key = self::urlKey($url);
            if (! isset($pages[$key]) && count($pages) < self::MAX_PAGES) {
                $pages[$key] = ['url' => $url, 'title' => $title, 'id' => $id];
            }
        };

        $add(self::homepageUrl($site), 'Home');

        foreach ($this->currentFailures($site) as $failure) {
            $add($failure['url'], $failure['title'] ?? null);
        }

        $perType = [];
        $candidates = $site->sitemapPages()
            ->select(['id', 'url', 'cpt_slug', 'page_title', 'health_checked_at'])
            // Never-checked pages sort first on both SQLite and MySQL.
            ->orderBy('health_checked_at')
            ->orderBy('id')
            ->cursor();

        foreach ($candidates as $page) {
            if (count($pages) >= self::MAX_PAGES) {
                break;
            }

            $type = $page->cpt_slug ?: 'page';
            if (($perType[$type] ?? 0) >= self::PAGES_PER_TYPE) {
                continue;
            }

            $url = self::absoluteUrl($page->url, $site->domain);
            $before = count($pages);
            $add($url, $page->page_title, $page->id);
            if (count($pages) > $before) {
                $perType[$type] = ($perType[$type] ?? 0) + 1;
            }
        }

        return array_values($pages);
    }

    /**
     * Fetch every page, a few at a time, and return the ones that failed.
     *
     * @param  array<int, array{url: string, title: ?string}>  $pages
     * @return array<int, array{url: string, title: ?string, reason: string, status_code: ?int}>
     */
    public function probe(array $pages): array
    {
        return $this->probePages($pages)['failures'];
    }

    /**
     * Fetch every page, a few at a time. A sitemap page that now returns 404
     * has most likely been removed and the sitemap not yet refreshed, so it is
     * kept apart as missing rather than failing the site. The homepage is never
     * given that benefit of the doubt.
     *
     * @param  array<int, array{url: string, title: ?string}>  $pages
     * @return array{failures: array<int, array>, missing: array<int, array>}
     */
    public function probePages(array $pages, ?string $homeUrl = null): array
    {
        if ($pages === []) {
            return ['failures' => [], 'missing' => []];
        }

        $results = Http::pool(function (Pool $pool) use ($pages) {
            foreach ($pages as $i => $page) {
                $pool->as((string) $i)
                    ->withUserAgent(self::USER_AGENT)
                    ->withHeaders(['Accept' => 'text/html,application/xhtml+xml'])
                    ->timeout(self::TIMEOUT_SECONDS)
                    ->withOptions(['allow_redirects' => ['max' => self::MAX_REDIRECTS]])
                    ->get($page['url']);
            }
        }, self::CONCURRENCY);

        $failures = [];
        $missing = [];
        foreach ($pages as $i => $page) {
            $problem = self::classify($results[(string) $i] ?? null);

            if ($problem === null) {
                continue;
            }

            $isHome = $homeUrl !== null && self::urlKey($page['url']) === self::urlKey($homeUrl);

            if ($homeUrl !== null && ! $isHome && $problem['status_code'] === 404) {
                $missing[] = [
                    'type' => 'missing_page',
                    'url' => $page['url'],
                    'title' => $page['title'] ?? null,
                    'message' => 'Page not found (HTTP 404)',
                ];

                continue;
            }

            $failures[] = [
                'url' => $page['url'],
                'title' => $page['title'] ?? null,
                'reason' => $problem['reason'],
                'status_code' => $problem['status_code'],
            ];
        }

        return ['failures' => $failures, 'missing' => $missing];
    }

    /**
     * Why this response counts as a failure, in words an editor can act on,
     * or null when the page loaded.
     *
     * @return array{reason: string, status_code: ?int}|null
     */
    public static function classify(Response|\Throwable|null $result): ?array
    {
        if (! $result instanceof Response) {
            $message = $result?->getMessage() ?? '';

            $reason = match (true) {
                stripos($message, 'timed out') !== false || stripos($message, 'cURL error 28') !== false => 'No response within '.self::TIMEOUT_SECONDS.' seconds',
                stripos($message, 'resolve host') !== false => 'The address could not be found (DNS)',
                stripos($message, 'redirect') !== false => 'Too many redirects',
                stripos($message, 'SSL') !== false || stripos($message, 'certificate') !== false => 'Could not connect securely (SSL problem)',
                default => 'Could not connect',
            };

            return ['reason' => $reason, 'status_code' => null];
        }

        $status = $result->status();
        $body = $result->body();

        // WordPress's own error pages come with a 500 or 503; naming the
        // message says more than the code does.
        foreach (self::FAILURE_MARKERS as $marker => $reason) {
            if (stripos($body, $marker) !== false) {
                return ['reason' => $reason, 'status_code' => $status];
            }
        }

        // PHP's own fatal error output names the file and line, which an
        // article that merely mentions the words "fatal error" won't.
        if (preg_match('/Fatal error\s*:.{0,1000}?\.php(?:\s+on line \d+|:\d+)/is', strip_tags($body))) {
            return ['reason' => 'Shows a PHP fatal error', 'status_code' => $status];
        }

        if ($status >= 400) {
            $reason = match (true) {
                $status === 404 => 'Page not found',
                $status === 403 || $status === 401 => 'Access refused (a firewall may be blocking the check)',
                $status === 429 => 'Too many requests (a firewall may be limiting the check)',
                $status >= 500 => 'Server error',
                default => 'Error response',
            };

            return ['reason' => "{$reason} (HTTP {$status})", 'status_code' => $status];
        }

        if (trim($body) === '') {
            return ['reason' => 'The page was blank', 'status_code' => $status];
        }

        return null;
    }

    /**
     * Store the run and move the site on. A failing page carries the time it
     * was first seen from check to check; one seen before makes the site
     * Failing rather than Problem.
     */
    private function record(Site $site, string $kind, Carbon $now, int $started, int $pagesChecked, array $failures, array $warnings, array $siteChanges = []): SiteHealthCheck
    {
        $previous = $this->currentFailures($site)->keyBy('url');
        $repeat = false;

        foreach ($failures as &$failure) {
            $before = $previous->get($failure['url']);
            $repeat = $repeat || $before !== null;
            $failure['first_seen'] = $before['first_seen'] ?? $now->toIso8601String();
        }
        unset($failure);

        $status = match (true) {
            $failures === [] => Site::HEALTH_OK,
            $repeat => Site::HEALTH_FAILING,
            default => Site::HEALTH_PROBLEM,
        };

        $check = $site->healthChecks()->create([
            'kind' => $kind,
            'checked_at' => $now,
            'pages_checked' => $pagesChecked,
            'failures' => $failures,
            'warnings' => $warnings,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1e6),
            'status' => $status,
        ]);

        $site->forceFill(array_merge($siteChanges, [
            'health_status' => $status,
            'health_checked_at' => $now,
            'health_problem_since' => $status === Site::HEALTH_OK ? null : ($site->health_problem_since ?? $now),
        ]))->save();

        $site->setRelation('latestHealthCheck', $check);

        return $check;
    }

    /**
     * The pages that failed on the site's last check, while it is in trouble.
     *
     * @return Collection<int, array>
     */
    public function currentFailures(Site $site): Collection
    {
        if (! $site->isUnhealthy()) {
            return collect();
        }

        return collect($site->latestHealthCheck?->failures ?? []);
    }

    /**
     * Run lengths of trouble in a site's history, newest first: from the first
     * check that found a failure to the next check that found none.
     *
     * @param  Collection<int, SiteHealthCheck>  $checks  oldest first
     * @return array<int, array{status: string, started_at: Carbon, ended_at: ?Carbon, pages: int}>
     */
    public static function spells(Collection $checks): array
    {
        $spells = [];
        $current = null;

        foreach ($checks as $check) {
            if ($check->status === Site::HEALTH_OK) {
                if ($current !== null) {
                    $current['ended_at'] = $check->checked_at;
                    $spells[] = $current;
                    $current = null;
                }
                continue;
            }

            $current ??= ['status' => $check->status, 'started_at' => $check->checked_at, 'ended_at' => null, 'urls' => []];

            if ($check->status === Site::HEALTH_FAILING) {
                $current['status'] = Site::HEALTH_FAILING;
            }

            foreach ($check->failures ?? [] as $failure) {
                $current['urls'][$failure['url']] = true;
            }
        }

        if ($current !== null) {
            $spells[] = $current;
        }

        return array_map(function (array $spell) {
            $spell['pages'] = count($spell['urls']);
            unset($spell['urls']);

            return $spell;
        }, array_reverse($spells));
    }

    public static function homepageUrl(Site $site): string
    {
        return 'https://'.$site->domain.'/';
    }

    /**
     * Sitemap entries can be relative; the wizard reads them against the
     * site's domain over https, and so does this.
     */
    public static function absoluteUrl(string $url, string $domain): string
    {
        $url = trim($url);

        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        if (str_starts_with($url, '//')) {
            return 'https:'.$url;
        }

        return 'https://'.$domain.'/'.ltrim($url, '/');
    }

    /** The same page with or without its trailing slash. */
    private static function urlKey(string $url): string
    {
        return strtolower(rtrim($url, '/'));
    }
}
