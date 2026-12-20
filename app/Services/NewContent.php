<?php

namespace App\Services;

use App\Mail\ContentPublished;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusLog;
use App\Models\EmailLog;
use App\Models\Site;
use App\Models\WordpressDraft;
use App\Support\AcfMap;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * New content for the WordPress connector to make into a draft post: content
 * that's been signed off, and new pages from websites without a content
 * designer once they're approved. The plugin creates the draft with every
 * section it can place filled in; an editor adds the rest and publishes it.
 * Nothing is ever published from here.
 */
class NewContent
{
    /**
     * New content waiting to be drafted on a website.
     *
     * @return Collection<int, array>
     */
    public function waitingFor(Site $site): Collection
    {
        return $this->requestsFor($site)
            ->reject(fn (ChangeRequest $request) => $request->wordpressDrafts->contains('site_id', $site->id))
            ->map(fn (ChangeRequest $request) => $this->describe($request, $site))
            ->filter()
            ->values();
    }

    /**
     * Record what happened to new content on a website: drafted, published
     * by an editor there, or the draft thrown away. Returns how many were
     * recorded.
     */
    public function record(Site $site, array $results, string $byName): int
    {
        $count = 0;

        DB::transaction(function () use ($site, $results, $byName, &$count) {
            $mine = $this->requestsFor($site)->keyBy('id');

            foreach ($results as $result) {
                $id = (int) ($result['id'] ?? 0);
                $draft = WordpressDraft::where('change_request_id', $id)->where('site_id', $site->id)->first();
                $request = $mine->get($id) ?? $draft?->request;
                if (! $request) {
                    continue;
                }

                $status = $result['status'] ?? null;
                $postId = (int) ($result['post_id'] ?? 0);

                if ($status === 'drafted' && ! $draft && $mine->has($id) && $postId > 0) {
                    WordpressDraft::create([
                        'change_request_id' => $id, 'site_id' => $site->id, 'post_id' => $postId,
                        'by_name' => Str::limit($byName, 200, ''),
                    ]);
                    $request->notes()->create(['note' => "Draft created on {$site->name} by ".Str::limit($byName, 200, '').' through WordPress. It goes live once an editor publishes it there.']);
                    $count++;
                } elseif ($status === 'published' && $draft && $draft->status !== 'published') {
                    $url = $this->onSite($result['url'] ?? null, $site);
                    $title = Str::limit(strip_tags((string) ($result['title'] ?? '')), 500, '') ?: null;
                    $draft->update(['status' => 'published', 'url' => $url, 'title' => $title, 'published_at' => now()]);
                    $this->published($request, $site, $url, $title);
                    $count++;
                } elseif ($status === 'discarded' && $draft && $draft->status !== 'published') {
                    // Thrown away before it was published: it can be drafted again.
                    $draft->delete();
                    $request->notes()->create(['note' => "The draft on {$site->name} was deleted in WordPress, so it's waiting to be drafted again."]);
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * Content that can be drafted on a website: signed off, or approved, and
     * for that website.
     *
     * @return Collection<int, ChangeRequest>
     */
    private function requestsFor(Site $site): Collection
    {
        return ChangeRequest::query()
            ->whereIn('status', WordpressConnector::STATUSES_TO_MAKE)
            ->where(fn ($q) => $q->where('request_type', 'content')->orWhere('is_new_page', true))
            ->where(fn ($q) => $q->where('site_id', $site->id)
                ->orWhereHas('additionalSites', fn ($sub) => $sub->where('sites.id', $site->id)))
            ->with(['items', 'additionalSites', 'wordpressDrafts', 'approvers', 'site.group'])
            ->get()
            ->filter(function (ChangeRequest $request) use ($site) {
                if ($request->isContentRequest()) {
                    return $request->canMovePastReferred();
                }

                // A new page from a website without a content designer: for that
                // website, and for its group's others when it's a shared need.
                return $request->is_new_page && ! $request->isIssue() && ! $request->isAccessRequest()
                    && ($request->site_id === $site->id || $request->additionalSites->contains('id', $site->id));
            })
            ->values();
    }

    /** The draft post as the plugin makes it. */
    private function describe(ChangeRequest $request, Site $site): ?array
    {
        $cptSlug = $request->isContentRequest() ? $request->contentCptType()?->slug : $request->cpt_slug;
        if (! $cptSlug) {
            return null;
        }

        [$values, $order] = $request->isContentRequest() ? $this->contentValues($request) : $this->itemValues($request);

        // A new need's local sections are for its own website: the group's
        // others write their own.
        if (! $request->isContentRequest() && $site->id !== $request->site_id) {
            $group = $request->site?->group;
            $order = array_values(array_filter($order, fn ($section) => ! $group?->isLocalSection($section)));
        }

        $fields = [];
        $byHand = [];
        foreach ($order as $section) {
            $value = $values[$section] ?? null;
            if ($this->isEmpty($value)) {
                continue;
            }
            $field = AcfMap::forNew($cptSlug, $section);
            $operation = $field ? $this->operation($field, $value) : null;

            if ($operation) {
                $fields[] = ['section' => $section] + $operation;
            } else {
                $byHand[] = ['section' => $section, 'text' => $this->asText($value)];
            }
        }

        return [
            'id' => $request->id,
            'reference' => $request->reference,
            'request_url' => route('admin.requests.show', $request),
            'requester' => $request->requester_name,
            'title' => $request->page_title ?: ($request->public_title ?: $request->reference),
            'post_type' => AcfMap::postType($cptSlug),
            'fields' => $fields,
            'by_hand' => $byHand,
        ];
    }

    /**
     * A content draft's sections, by name, in the order they're written.
     *
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    private function contentValues(ChangeRequest $request): array
    {
        $fields = $request->contentFields();

        if ($fields === [] || blank($request->draft_fields)) {
            // Written as one block: it goes in the main text if the type has
            // one, and otherwise an editor places it.
            $main = collect($fields)->contains('name', 'Main content') ? 'Main content' : 'The copy';

            return [[$main => (string) $request->draft_content], [$main]];
        }

        $values = $request->draft_fields ?? [];
        $order = collect($fields)->pluck('name')->filter()->values()->all();

        // Sub-fields in the order they were set up, so links and answers read as written.
        foreach ($fields as $field) {
            $name = $field['name'] ?? null;
            $subs = $field['sub_fields'] ?? [];
            if (! $name || ! $subs || ! is_array($values[$name] ?? null)) {
                continue;
            }
            $values[$name] = ! empty($field['repeatable'])
                ? collect($values[$name])->filter(fn ($row) => is_array($row))->map(fn ($row) => ChangeRequest::orderSubFields($row, $subs)->all())->filter()->values()->all()
                : ChangeRequest::orderSubFields($values[$name], $subs)->all();
        }

        return [$values, array_values(array_unique($order))];
    }

    /**
     * A new page's sections from its changes, as the request form wrote them:
     * one change per section, or per entry in a repeating one.
     *
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    private function itemValues(ChangeRequest $request): array
    {
        $values = [];
        $order = [];

        foreach ($request->items->where('status', '!=', 'not_done')->sortBy('sort_order') as $item) {
            $section = preg_replace('/ #\d+$/', '', (string) $item->content_area) ?: 'The page';
            $order[] = $section;
            $field = AcfMap::forNew($request->cpt_slug, $section);
            $text = (string) $item->description;

            if (($field['type'] ?? null) === 'repeater') {
                $values[$section][] = AcfMap::parts($text);
            } elseif (($field['type'] ?? null) === 'group') {
                $values[$section] = AcfMap::parts($text);
            } else {
                $values[$section] = isset($values[$section]) ? $values[$section]."\n\n".$text : $text;
            }
        }

        return [$values, array_values(array_unique($order))];
    }

    /** How the plugin writes one section into the theme's fields, or null to leave it for an editor. */
    private function operation(array $field, mixed $value): ?array
    {
        $base = ['type' => $field['type'], 'key' => $field['key'], 'parent' => $field['parent'] ?? null];

        if (in_array($field['type'], ['text', 'flexible'], true)) {
            if (is_array($value)) {
                return null;
            }

            return $base + array_filter(['layout' => $field['layout'] ?? null, 'sub' => $field['sub'] ?? null]) + ['value' => (string) $value];
        }

        if ($field['type'] === 'group') {
            $row = is_array($value) ? $this->row($field['sub'], $value) : [];

            return $row ? $base + ['value' => $row] : null;
        }

        if ($field['type'] === 'repeater') {
            $rows = collect(is_array($value) ? $value : [])
                ->map(fn ($row) => is_array($row) ? $this->row($field['sub'], $row) : [])
                ->filter()->values()->all();

            return $rows ? $base + ['rows' => $rows] : null;
        }

        return null;
    }

    /** A group or entry's parts, keyed by the theme's sub-field keys. */
    private function row(array $subs, array $parts): array
    {
        $row = [];
        foreach ($subs as $label => $sub) {
            $value = trim((string) ($parts[$label] ?? ''));
            if ($value === '') {
                continue;
            }
            $row[$sub['key']] = $sub['type'] === 'link'
                ? ['url' => $value, 'title' => trim((string) ($parts['Title'] ?? '')), 'target' => '']
                : $value;
        }

        return $row;
    }

    private function asText(mixed $value): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        return collect($value)->map(fn ($entry) => is_array($entry)
            ? collect($entry)->filter(fn ($v) => filled($v))->map(fn ($v, $k) => is_string($k) ? "{$k}: {$v}" : (string) $v)->implode("\n")
            : (string) $entry)->filter()->implode("\n\n");
    }

    private function isEmpty(mixed $value): bool
    {
        return is_array($value)
            ? collect($value)->flatten()->filter(fn ($v) => filled($v))->isEmpty()
            : trim((string) $value) === '';
    }

    /** A published address is only kept if it's on that website. */
    private function onSite(?string $url, Site $site): ?string
    {
        return $url && WordpressConnector::isOnSite($url, $site) ? Str::limit($url, 2000, '') : null;
    }

    /**
     * An editor published the draft on a website: record where, and finish the
     * request once it's live everywhere it's for.
     */
    private function published(ChangeRequest $request, Site $site, ?string $url, ?string $title): void
    {
        $request->notes()->create(['note' => "Published on {$site->name}".($url ? " at {$url}" : '').'.']);

        if ($request->isContentRequest()) {
            if ($site->id === $request->site_id) {
                $request->update(array_filter(['published_url' => $url, 'published_title' => $title]));
            } elseif ($request->additionalSites->contains('id', $site->id)) {
                $request->additionalSites()->updateExistingPivot($site->id, array_filter(['published_url' => $url, 'published_title' => $title]));
            }
            $this->finishContentIfLiveEverywhere($request);

            return;
        }

        // A new page: it's now a listed page like any other, on each website.
        if ($site->id === $request->site_id) {
            $request->update(array_filter(['applied_at' => now(), 'page_url' => $url]));
        } elseif ($request->additionalSites->contains('id', $site->id)) {
            $request->additionalSites()->updateExistingPivot($site->id, array_filter(['applied_at' => now(), 'page_url' => $url]));
        }
        RequestCompletion::finishIfMadeEverywhere($request);
    }

    private function finishContentIfLiveEverywhere(ChangeRequest $request): void
    {
        $request->refresh()->load(['site', 'additionalSites', 'wordpressDrafts']);
        if (! in_array($request->status, WordpressConnector::STATUSES_TO_MAKE, true)) {
            return;
        }

        $siteIds = $request->allSites()->pluck('id');
        $published = $request->wordpressDrafts->where('status', 'published')->pluck('site_id');
        if ($siteIds->isEmpty() || $siteIds->diff($published)->isNotEmpty()) {
            return;
        }

        $oldStatus = $request->status;
        $request->update(['status' => 'done', 'scheduled_date' => null]);
        ChangeRequestStatusLog::create([
            'change_request_id' => $request->id, 'user_id' => null,
            'old_status' => $oldStatus, 'new_status' => 'done',
        ]);
        $request->notes()->create(['note' => $siteIds->count() > 1
            ? "Live: published on all {$siteIds->count()} websites."
            : 'Live: published on the website.']);
        AuditService::log(
            action: 'status_changed',
            model: $request,
            description: "Status changed on {$request->reference}: {$oldStatus} → done (published in WordPress)",
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => 'done'],
        );

        // As when the team marks it Live: the suggester, then confirmed watchers.
        EmailLog::dispatch($request->requester_email, new ContentPublished($request), $request);
        $request->watchers()->confirmed()->get()
            ->reject(fn ($w) => $w->email === $request->requester_email)
            ->each(fn ($w) => EmailLog::dispatch($w->email, new ContentPublished($request, $w), $request));
    }
}
