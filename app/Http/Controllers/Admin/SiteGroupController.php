<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SharedPage;
use App\Models\SharedPageLink;
use App\Models\Site;
use App\Models\SiteGroup;
use App\Models\SitemapPage;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SharedPageMatcher;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Groups of websites that share their Needs. Each group's page shows which
 * needs are shared, and the pages to check: ones whose address differs from
 * the other websites', or that only one website has.
 */
class SiteGroupController extends Controller
{
    public function __construct(private SharedPageMatcher $matcher) {}

    public function index()
    {
        $groups = SiteGroup::with('sites')->withCount('sharedPages')->orderBy('name')->get();

        return view('admin.site-groups.index', compact('groups'));
    }

    public function create()
    {
        return $this->form(new SiteGroup());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, new SiteGroup());
        $group = SiteGroup::create($data['group']);
        $this->moveSites($group, $data['site_ids']);

        AuditService::log(action: 'created', model: $group, description: "Created site group: {$group->name}", newValues: $data);

        $this->matcher->match($group->fresh());

        return redirect()->route('admin.site-groups.show', $group)->with('success', 'Site group created. Needs with the same address on more than one website are now linked.');
    }

    public function show(SiteGroup $siteGroup)
    {
        $siteGroup->load(['sites', 'sharedPages.links.site']);
        $unmatched = $this->matcher->unmatched($siteGroup);

        return view('admin.site-groups.show', [
            'group' => $siteGroup,
            'drift' => app(\App\Services\DriftFinder::class)->find($siteGroup),
            // The open drift request for each need, if it has one.
            'driftRequests' => \App\Models\SharedDriftFinding::whereIn('shared_page_id', $siteGroup->sharedPages->pluck('id'))
                ->whereNotNull('change_request_id')->with('changeRequest')->get()
                ->filter(fn ($f) => $f->changeRequest && ! in_array($f->changeRequest->status, \App\Models\ChangeRequest::TERMINAL_STATUSES, true))
                ->mapWithKeys(fn ($f) => [$f->shared_page_id => $f->changeRequest]),
            'suggested' => $unmatched->filter(fn ($row) => $row['suggestion'])->values(),
            'single' => $unmatched->reject(fn ($row) => $row['suggestion'])->values(),
        ]);
    }

    /** Open a request to bring a need's shared sections back into line. */
    public function driftRequest(Request $request, SiteGroup $siteGroup)
    {
        $data = $request->validate([
            'shared_page_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('shared_pages', 'id')->where('site_group_id', $siteGroup->id)],
        ]);
        $forPage = app(\App\Services\DriftFinder::class)->find($siteGroup)['differences']
            ->filter(fn ($d) => $d['shared']->id === (int) $data['shared_page_id'])->values();

        if ($forPage->isEmpty()) {
            return back()->with('error', 'That need no longer differs between websites.');
        }

        $changeRequest = app(\App\Services\DriftTickets::class)->open($siteGroup, $forPage);

        return redirect()->route('admin.requests.show', $changeRequest)
            ->with('success', "{$changeRequest->reference} is waiting at Requested: check which wording is right, then send it for approval.");
    }

    /**
     * Say a difference between websites is intended, for the wording as it
     * is now; or, without a fingerprint, take that back.
     */
    public function intended(Request $request, SiteGroup $siteGroup)
    {
        $data = $request->validate([
            'shared_page_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('shared_pages', 'id')->where('site_group_id', $siteGroup->id)],
            'section' => ['required', 'string', 'max:255'],
            'fingerprint' => ['nullable', 'string', 'size:64'],
        ]);
        $where = ['shared_page_id' => $data['shared_page_id'], 'section' => $data['section']];
        $title = \App\Models\SharedPage::find($data['shared_page_id'])->title;

        if ($data['fingerprint'] ?? null) {
            \App\Models\SharedDriftException::updateOrCreate($where, ['fingerprint' => $data['fingerprint'], 'marked_by_id' => auth()->id()]);
            AuditService::log(action: 'updated', model: $siteGroup, description: "Marked a difference as intended: {$title}, {$data['section']}");

            return back()->with('success', "{$title}: the difference in {$data['section']} is marked as intended.");
        }

        \App\Models\SharedDriftException::where($where)->delete();
        AuditService::log(action: 'updated', model: $siteGroup, description: "Unmarked an intended difference: {$title}, {$data['section']}");

        return back()->with('success', "{$title}: {$data['section']} is listed as a difference again.");
    }

    public function edit(SiteGroup $siteGroup)
    {
        return $this->form($siteGroup);
    }

    public function update(Request $request, SiteGroup $siteGroup)
    {
        $old = $siteGroup->only(['name', 'local_sections', 'default_approvers', 'default_assignee_id']) + ['site_ids' => $siteGroup->sites->pluck('id')->all()];
        $data = $this->validated($request, $siteGroup);
        $siteGroup->update($data['group']);
        $this->moveSites($siteGroup, $data['site_ids']);

        AuditService::log(action: 'updated', model: $siteGroup, description: "Updated site group: {$siteGroup->name}", oldValues: $old, newValues: $data);

        $this->matcher->match($siteGroup->fresh());

        return redirect()->route('admin.site-groups.show', $siteGroup)->with('success', 'Site group saved.');
    }

    public function destroy(SiteGroup $siteGroup)
    {
        $name = $siteGroup->name;
        Site::where('site_group_id', $siteGroup->id)->update(['site_group_id' => null]);
        $siteGroup->delete();

        AuditService::log(action: 'deleted', model: $siteGroup, description: "Deleted site group: {$name}", oldValues: ['name' => $name]);

        return redirect()->route('admin.site-groups.index')->with('success', 'Site group deleted. Its websites keep their own approvers.');
    }

    /** Link again by address, for pages added since. */
    public function match(SiteGroup $siteGroup)
    {
        $linked = $this->matcher->match($siteGroup);

        return redirect()->route('admin.site-groups.show', $siteGroup)
            ->with('success', $linked ? "{$linked} ".str('page')->plural($linked).' linked by address.' : 'Nothing new to link by address.');
    }

    /**
     * Link a website's page to a shared need, or to another website's page.
     * Both are named by id so the form can't link pages outside the group.
     */
    public function link(Request $request, SiteGroup $siteGroup)
    {
        $siteIds = $siteGroup->sites->pluck('id');
        $data = $request->validate([
            'page_id' => ['required', Rule::exists('sitemap_pages', 'id')->whereIn('site_id', $siteIds->all())->where('cpt_slug', $siteGroup->shared_cpt_slug)],
            'shared_page_id' => ['nullable', Rule::exists('shared_pages', 'id')->where('site_group_id', $siteGroup->id)],
            'other_page_id' => ['nullable', 'required_without:shared_page_id', Rule::exists('sitemap_pages', 'id')->whereIn('site_id', $siteIds->all())->where('cpt_slug', $siteGroup->shared_cpt_slug)],
        ], [
            'other_page_id.required_without' => 'Choose the need to link it to.',
        ]);

        $page = SitemapPage::findOrFail($data['page_id']);

        if (! empty($data['shared_page_id'])) {
            $shared = SharedPage::findOrFail($data['shared_page_id']);
            if ($shared->links()->where('site_id', $page->site_id)->exists()) {
                return back()->with('error', 'That website already has a page linked to this need.');
            }
            $this->matcher->linkToShared($shared, $page);
        } else {
            $other = SitemapPage::findOrFail($data['other_page_id']);
            if ($other->site_id === $page->site_id) {
                return back()->with('error', 'Choose pages on two different websites.');
            }
            $existing = SharedPage::forPage($other->site_id, $other->url);
            $shared = $existing ?? $this->matcher->linkPages($siteGroup, $page, $other);
            if ($existing) {
                if ($existing->links()->where('site_id', $page->site_id)->exists()) {
                    return back()->with('error', 'That website already has a page linked to this need.');
                }
                $this->matcher->linkToShared($existing, $page);
            }
        }

        AuditService::log(action: 'updated', model: $siteGroup, description: "Linked {$page->url} to shared need: {$shared->title}");

        return redirect()->to(route('admin.site-groups.show', $siteGroup).'#to-check')->with('success', 'Linked.');
    }

    public function unlink(SiteGroup $siteGroup, SharedPageLink $link)
    {
        abort_unless($link->sharedPage?->site_group_id === $siteGroup->id, 404);

        $title = $link->sharedPage->title;
        $url = $link->url();
        $this->matcher->unlink($link);

        AuditService::log(action: 'updated', model: $siteGroup, description: "Unlinked {$url} from shared need: {$title}");

        return redirect()->to(route('admin.site-groups.show', $siteGroup).'#shared-needs')->with('success', 'Unlinked. That page is now this website\'s own.');
    }

    private function form(SiteGroup $group)
    {
        return view('admin.site-groups.form', [
            'group' => $group,
            'sites' => Site::orderBy('name')->get(),
            'sections' => $group->exists ? $group->sections() : (new SiteGroup())->sections(),
            'adminUsers' => User::admins()->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, SiteGroup $group): array
    {
        $sectionNames = collect((new SiteGroup())->sections())->pluck('name')->all();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('site_groups', 'name')->ignore($group->id)],
            'site_ids' => 'nullable|array',
            'site_ids.*' => 'integer|exists:sites,id',
            'local_sections' => 'nullable|array',
            'local_sections.*' => ['string', Rule::in($sectionNames)],
            'default_approvers' => 'nullable|array',
            'default_approvers.*.name' => 'required|string|max:255',
            'default_approvers.*.email' => 'nullable|email|max:255',
            'default_approvers.*.group' => 'nullable|string|max:255',
            'default_assignee_id' => ['nullable', Rule::exists('users', 'id')],
        ]);

        return [
            'group' => [
                'name' => $data['name'],
                'local_sections' => array_values($data['local_sections'] ?? []),
                'default_approvers' => collect($data['default_approvers'] ?? [])
                    ->filter(fn ($a) => ! empty($a['name']))
                    ->map(fn ($a) => ['name' => $a['name'], 'email' => $a['email'] ?? null, 'group' => ($a['group'] ?? null) ?: null])
                    ->values()->all(),
                'default_assignee_id' => ($data['default_assignee_id'] ?? null) ?: null,
            ],
            'site_ids' => array_map('intval', $data['site_ids'] ?? []),
        ];
    }

    /** A website is in one group at most: ticking it here moves it here. */
    private function moveSites(SiteGroup $group, array $siteIds): void
    {
        Site::where('site_group_id', $group->id)->whereNotIn('id', $siteIds)->update(['site_group_id' => null]);
        Site::whereIn('id', $siteIds)->update(['site_group_id' => $group->id]);
    }
}
