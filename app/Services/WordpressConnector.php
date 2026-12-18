<?php

namespace App\Services;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestItem;
use App\Models\ChangeRequestItemSite;
use App\Models\Setting;
use App\Models\Site;
use App\Support\AcfMap;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The ACME Change end of the WordPress connector. Each website's plugin
 * fetches the approved changes waiting for it, signed so it knows they came
 * from here, and says how each went. Trust runs one way: the website holds
 * its key; ACME Change never connects to WordPress.
 */
class WordpressConnector
{
    public const STATUSES_TO_MAKE = ['approved', 'scheduled'];

    /**
     * A new key for a website, replacing any old one. Returned once, as the
     * connection code to paste into the plugin; only its hash is kept.
     */
    public function newKey(Site $site): string
    {
        $key = 'acme_'.Str::random(40);
        $site->forceFill(['plugin_key_hash' => hash('sha256', $key)])->save();

        return rtrim(strtr(base64_encode(json_encode([
            'v' => 1,
            'url' => rtrim(config('app.url'), '/'),
            'key' => $key,
            'public_key' => base64_encode($this->publicKey()),
            'site' => $site->name,
        ])), '+/', '-_'), '=');
    }

    /**
     * A one-time pass for the plugin's "Connect to ACME Change" button: a
     * super admin approves here, the browser carries this back to WordPress,
     * and the plugin swaps it for a connection code. It works once, for ten
     * minutes, so it doesn't matter that it travels in a web address.
     */
    public function grantFor(Site $site): string
    {
        $grant = 'acmeg_'.Str::random(48);
        Cache::put(self::grantKey($grant), $site->id, now()->addMinutes(10));

        return $grant;
    }

    /** The website a grant was made for, using it up. */
    public function claim(?string $grant): ?Site
    {
        if (! $grant || ! str_starts_with($grant, 'acmeg_')) {
            return null;
        }
        $siteId = Cache::pull(self::grantKey($grant));

        return $siteId ? Site::where('id', $siteId)->where('is_active', true)->first() : null;
    }

    private static function grantKey(string $grant): string
    {
        return 'connector-grant:'.hash('sha256', $grant);
    }

    /** Whether an address is on this website, so its connection goes nowhere else. */
    public static function isOnSite(?string $url, Site $site): bool
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url((string) $url, PHP_URL_SCHEME));
        $bare = fn (string $h) => preg_replace('/^www\./', '', $h);

        return $host !== ''
            && ($scheme === 'https' || ($scheme === 'http' && app()->environment('local', 'testing')))
            && $bare($host) === $bare(strtolower($site->domain));
    }

    public function siteForKey(?string $key): ?Site
    {
        if (! $key || ! str_starts_with($key, 'acme_')) {
            return null;
        }

        return Site::where('plugin_key_hash', hash('sha256', $key))->where('is_active', true)->first();
    }

    /** Signs a response body, so the plugin knows it came from here. */
    public function sign(string $body): string
    {
        return base64_encode(sodium_crypto_sign_detached($body, $this->secretKey()));
    }

    public function publicKey(): string
    {
        return sodium_crypto_sign_publickey($this->keyPair());
    }

    private function secretKey(): string
    {
        return sodium_crypto_sign_secretkey($this->keyPair());
    }

    private function keyPair(): string
    {
        $stored = Setting::get('connector_signing_key');
        if ($stored) {
            return base64_decode($stored);
        }

        $pair = sodium_crypto_sign_keypair();
        Setting::set('connector_signing_key', base64_encode($pair));

        return $pair;
    }

    /**
     * Every change waiting to be made on a website: approved, not yet done
     * there, and not marked "not done" by the team.
     *
     * @return Collection<int, array>
     */
    public function waitingFor(Site $site): Collection
    {
        return $this->itemsFor($site)
            ->reject(fn ($row) => $row['item']->siteResults->contains('site_id', $site->id))
            ->map(fn ($row) => $this->describe($row['item'], $row['request'], $row['page_url']))
            ->values();
    }

    /**
     * Record how changes went on a website. Only changes waiting for that
     * website are accepted. Returns how many were recorded.
     */
    public function record(Site $site, array $results, string $byName): int
    {
        $mine = $this->itemsFor($site)->keyBy(fn ($row) => $row['item']->id);
        $touched = collect();
        $count = 0;

        DB::transaction(function () use ($site, $results, $byName, $mine, &$touched, &$count) {
            foreach ($results as $result) {
                $row = $mine->get((int) ($result['id'] ?? 0));
                $status = $result['status'] ?? null;
                if (! $row || ! in_array($status, ChangeRequestItemSite::STATUSES, true)) {
                    continue;
                }

                ChangeRequestItemSite::updateOrCreate(
                    ['change_request_item_id' => $row['item']->id, 'site_id' => $site->id],
                    ['status' => $status, 'note' => Str::limit((string) ($result['note'] ?? ''), 2000, '') ?: null, 'by_name' => Str::limit($byName, 200, '')],
                );
                $touched->put($row['request']->id, $row['request']);
                $count++;
            }

            foreach ($touched as $request) {
                $this->settle($request, $site);
            }
        });

        return $count;
    }

    /**
     * After a website reports in: say what happened on the request, tick the
     * website once every change is made there, and mark each change done
     * once it's made on every website it's for.
     */
    private function settle(ChangeRequest $request, Site $site): void
    {
        $request->load(['items.siteResults', 'additionalSites', 'site.group']);
        $forSite = $this->itemsOf($request, $site);
        $results = $forSite->map(fn ($item) => $item->siteResults->firstWhere('site_id', $site->id))->filter();

        $made = $results->whereIn('status', ['applied', 'by_hand']);
        $skipped = $results->where('status', 'skipped');
        $byName = $results->pluck('by_name')->filter()->last();

        $lines = [];
        if ($made->isNotEmpty()) {
            $lines[] = "{$made->count()} ".Str::plural('change', $made->count())." made on {$site->name}".($byName ? " by {$byName}" : '').' through WordPress.';
        }
        foreach ($skipped as $skip) {
            $lines[] = "Not made on {$site->name}: ".($skip->item->content_area ?: 'a change').' — '.($skip->note ?: 'no reason given').'.';
        }
        if ($lines) {
            $request->notes()->create(['note' => implode("\n", $lines)]);
        }

        // Every change for this website made there: tick it off.
        if ($forSite->isNotEmpty() && $made->count() === $forSite->count()) {
            if ($site->id === $request->site_id) {
                $request->update(['applied_at' => now()]);
            } elseif ($request->additionalSites->contains('id', $site->id)) {
                $request->additionalSites()->updateExistingPivot($site->id, ['applied_at' => now()]);
            }
        }

        foreach ($request->items as $item) {
            $sites = $this->sitesOf($request, $item);
            $done = $sites->every(fn ($siteId) => in_array($item->siteResults->firstWhere('site_id', $siteId)?->status, ['applied', 'by_hand'], true));
            if ($sites->isNotEmpty() && $done && $item->status !== 'done') {
                $item->update(['status' => 'done']);
            }
        }

        RequestCompletion::finishIfMadeEverywhere($request);
    }

    /**
     * The changes this website is due to make, with the address of the page
     * on it: its own requests, and changes to shared sections of a need it
     * shares with others in its group.
     *
     * @return Collection<int, array{item: ChangeRequestItem, request: ChangeRequest, page_url: string}>
     */
    private function itemsFor(Site $site): Collection
    {
        $requests = ChangeRequest::query()
            ->whereIn('status', self::STATUSES_TO_MAKE)
            ->where('is_new_page', false)
            ->where(fn ($q) => $q->where('site_id', $site->id)
                ->orWhereHas('additionalSites', fn ($sub) => $sub->where('sites.id', $site->id)->whereNotNull('change_request_sites.page_url')))
            ->with(['items.siteResults', 'additionalSites', 'site.group', 'approvers'])
            ->get()
            ->filter(fn ($request) => ! $request->isContentRequest() && ! $request->isIssue() && ! $request->isAccessRequest());

        return $requests->flatMap(function (ChangeRequest $request) use ($site) {
            $pageUrl = $site->id === $request->site_id
                ? $request->page_url
                : $request->additionalSites->firstWhere('id', $site->id)?->pivot->page_url;

            return $this->itemsOf($request, $site)->map(fn ($item) => [
                'item' => $item, 'request' => $request, 'page_url' => $pageUrl,
            ]);
        })->values();
    }

    /** A request's changes due on a website. Elsewhere in a group, only shared sections. */
    private function itemsOf(ChangeRequest $request, Site $site): Collection
    {
        $items = $request->items->where('status', '!=', 'not_done');

        if ($site->id === $request->site_id) {
            return $items->values();
        }

        $group = $request->site?->group;

        return $items->reject(fn ($item) => $group?->isLocalSection($item->content_area))->values();
    }

    /** @return Collection<int, int> the websites a change is made on */
    private function sitesOf(ChangeRequest $request, ChangeRequestItem $item): Collection
    {
        $sites = collect([$request->site_id]);
        $group = $request->site?->group;

        if (! $group?->isLocalSection($item->content_area)) {
            $sites = $sites->concat($request->additionalSites->filter(fn ($s) => $s->pivot->page_url)->pluck('id'));
        }

        return $sites->unique()->values();
    }

    /**
     * One change as the plugin sees it. `operation` says how to make it in
     * the theme's fields; without one, it's made by hand and ticked off.
     */
    private function describe(ChangeRequestItem $item, ChangeRequest $request, string $pageUrl): array
    {
        return [
            'id' => $item->id,
            'reference' => $request->reference,
            'request_url' => route('admin.requests.show', $request),
            'requester' => $request->requester_name,
            'approved_at' => ($at = $request->approvers->max('responded_at')) ? \Illuminate\Support\Carbon::parse($at)->toIso8601String() : null,
            'page' => [
                'path' => \App\Models\SharedPageLink::pathOf($pageUrl),
                'title' => $request->page_title,
                'post_type' => $request->cpt_slug ? AcfMap::postType($request->cpt_slug) : null,
            ],
            'section' => $item->content_area,
            'action' => $item->action_type,
            'text' => $item->description,
            'was' => $item->current_content,
            'operation' => $this->operation($item, $request->cpt_slug),
        ];
    }

    private function operation(ChangeRequestItem $item, ?string $cptSlug): ?array
    {
        $field = AcfMap::for($cptSlug, $item->content_area);
        if (! $field || ! in_array($item->action_type, ['add', 'change', 'delete'], true)) {
            return null;
        }

        $base = ['type' => $field['type'], 'key' => $field['key'], 'parent' => $field['parent'] ?? null];

        if ($field['type'] === 'text') {
            return $base + ['value' => $item->description, 'was' => $item->current_content];
        }

        // Group and repeating sections: the form writes "**Part:** text".
        $parts = AcfMap::parts($item->action_type === 'delete' ? ($item->current_content ?: $item->description) : $item->description);
        $value = [];
        foreach ($field['sub'] as $label => $sub) {
            if (! array_key_exists($label, $parts)) {
                continue;
            }
            $value[$sub['key']] = $sub['type'] === 'link'
                ? ['url' => $parts[$label], 'title' => $parts['Title'] ?? '', 'target' => '']
                : $parts[$label];
        }

        if ($value === [] && $item->action_type !== 'delete') {
            return null; // Nothing it can place: make it by hand.
        }

        return $base + [
            'sub' => collect($field['sub'])->map(fn ($sub, $label) => ['label' => $label] + $sub)->values()->all(),
            'value' => $value,
            // For changing or removing an entry: what it says now, to find it by.
            'was' => $item->action_type === 'delete' ? ($item->description ?: $item->current_content) : $item->current_content,
        ];
    }
}
