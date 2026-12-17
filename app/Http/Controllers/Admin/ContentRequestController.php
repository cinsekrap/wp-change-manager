<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChangeRequest;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Content the team starts itself.
 *
 * Everything else in this tool begins with somebody asking for it. A content
 * designer working from a strategy, a gap analysis or a content audit has no
 * requester to point at and may not yet know which site the page belongs to —
 * "content we want to exist" is a legitimate state. It still enters at
 * `suggested` and goes through the same gates as a suggestion from the wizard,
 * because the point of those gates is that nothing is committed until it is
 * agreed, whoever raised it.
 *
 * Every field here is optional bar the working title: the designer can fill in
 * as much of the brief as they already know and leave the rest.
 */
class ContentRequestController extends Controller
{
    /** The brief answers this form asks for. Anything else stored is kept. */
    private const BRIEF_KEYS = ['achieve', 'know_or_do', 'audience', 'measure', 'already_exists', 'already_exists_detail', 'existing_wording'];

    public function create()
    {
        return view('admin.requests.create-content', [
            'sites' => Site::where('is_active', true)->orderBy('name')->get(),
            'adminUsers' => User::admins()->orderBy('name')->get(),
            'contentTypes' => config('content-types'),
            'audiences' => config('content-audiences'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate(array_merge($this->briefRules(), [
            'page_title' => 'required|string|max:255',
            'assigned_to' => 'nullable|exists:users,id',
            'priority' => ['nullable', Rule::in(ChangeRequest::PRIORITIES)],
        ]));

        // The main home cannot also be an additional site, and an additional site
        // list of one that repeats the home is just noise.
        $additional = collect($validated['additional_site_ids'] ?? [])
            ->reject(fn ($id) => (int) $id === (int) ($validated['site_id'] ?? 0))
            ->values();

        $brief = collect($validated['brief'] ?? [])
            ->only(self::BRIEF_KEYS)
            ->filter(fn ($value) => filled($value))
            ->all();

        $changeRequest = DB::transaction(function () use ($validated, $additional, $brief) {
            $changeRequest = ChangeRequest::create([
                'reference' => ChangeRequest::generateReference(),
                'request_type' => 'content',
                'site_id' => $validated['site_id'] ?? null,
                // Content has no page until it is published; the wizard uses the
                // same placeholder so page history skips the whole lane.
                'page_url' => 'new-content',
                'page_title' => $validated['page_title'],
                'cpt_slug' => 'content',
                'is_new_page' => true,
                'content_type' => $validated['content_type'] ?? null,
                'content_brief' => $brief ?: null,
                // Enters at the same gate as a suggestion from the public wizard.
                'status' => 'suggested',
                'priority' => $validated['priority'] ?? 'normal',
                'assigned_to' => $validated['assigned_to'] ?? null,
                'deadline_date' => $validated['deadline_date'] ?? null,
                'deadline_reason' => $validated['deadline_reason'] ?? null,
                // No requester: nobody asked for this, so there is nobody to
                // acknowledge, chase or tell when it publishes.
                'requester_name' => null,
                'requester_email' => null,
            ]);

            if ($additional->isNotEmpty()) {
                $changeRequest->additionalSites()->sync($additional->all());
            }

            return $changeRequest;
        });

        return redirect()
            ->route('admin.requests.show', $changeRequest)
            ->with('success', "Content {$changeRequest->reference} created. Add a public title to show it on the public list.");
    }

    /**
     * The same questions as the create form, answered later. The create form
     * says only the title is needed, so everything it skips has to be fillable
     * afterwards — a job type chosen here is what gives the copy its fields.
     */
    public function edit(ChangeRequest $changeRequest)
    {
        abort_unless($changeRequest->isContentRequest(), 404);

        $changeRequest->load('additionalSites');

        return view('admin.requests.create-content', [
            'changeRequest' => $changeRequest,
            'sites' => Site::where('is_active', true)->orderBy('name')->get(),
            'contentTypes' => config('content-types'),
            'audiences' => config('content-audiences'),
        ]);
    }

    public function update(Request $request, ChangeRequest $changeRequest)
    {
        abort_unless($changeRequest->isContentRequest(), 404);

        $validated = $request->validate(array_merge($this->briefRules(), [
            // A suggestion from the public form has no working title, and
            // editing its brief should not make one up.
            'page_title' => 'nullable|string|max:255',
        ]));

        $changeRequest->load(['site', 'additionalSites']);
        $before = $this->briefSnapshot($changeRequest);
        $oldPageType = $changeRequest->contentCptType()?->id;

        $home = isset($validated['site_id']) ? (int) $validated['site_id'] : null;
        $additional = collect($validated['additional_site_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $id === $home)
            ->unique()
            ->values();

        // Answers this form does not ask stay as they were; the ones it asks
        // are replaced, so clearing a box clears the answer.
        $brief = collect($changeRequest->content_brief ?? [])
            ->except(self::BRIEF_KEYS)
            ->merge(collect($validated['brief'] ?? [])->only(self::BRIEF_KEYS)->filter(fn ($value) => filled($value)))
            ->all();

        DB::transaction(function () use ($changeRequest, $validated, $home, $additional, $brief, $oldPageType) {
            // Addresses already recorded follow their site, whichever of main
            // home or additional site it now is.
            $published = $changeRequest->allSites()
                ->mapWithKeys(fn ($site) => [$site->id => $changeRequest->publishedFor($site->id)]);

            $changeRequest->fill([
                'page_title' => $validated['page_title'] ?? null,
                'content_type' => $validated['content_type'] ?? null,
                'site_id' => $home,
                'published_url' => $home ? ($published[$home]['published_url'] ?? null) : null,
                'published_title' => $home ? ($published[$home]['published_title'] ?? null) : null,
                'deadline_date' => $validated['deadline_date'] ?? null,
                'deadline_reason' => $validated['deadline_reason'] ?? null,
                'content_brief' => $brief ?: null,
            ]);

            // Fields written for another page type mean nothing to this one.
            // The copy itself is kept and offered for moving into the new fields.
            if ($changeRequest->contentCptType()?->id !== $oldPageType) {
                $changeRequest->draft_fields = null;
                $changeRequest->draft_field_config = null;
            }

            $changeRequest->save();

            $changeRequest->additionalSites()->sync(
                $additional->mapWithKeys(fn ($id) => [$id => [
                    'published_url' => $published[$id]['published_url'] ?? null,
                    'published_title' => $published[$id]['published_title'] ?? null,
                ]])->all()
            );
        });

        $after = $this->briefSnapshot($changeRequest->fresh(['additionalSites']));
        $changed = array_keys(array_filter($after, fn ($value, $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));

        if ($changed) {
            AuditService::log(
                action: 'content_brief_updated',
                model: $changeRequest,
                description: "Brief edited on {$changeRequest->reference}",
                oldValues: array_intersect_key($before, array_flip($changed)),
                newValues: array_intersect_key($after, array_flip($changed)),
            );
        }

        return redirect()
            ->to(route('admin.requests.show', $changeRequest).'#brief')
            ->with('success', $changed ? 'Brief saved.' : 'No changes to save.');
    }

    /** Rules shared by creating content and editing its brief. */
    private function briefRules(): array
    {
        return [
            'content_type' => ['nullable', Rule::in(array_keys(config('content-types')))],
            'site_id' => 'nullable|exists:sites,id',
            'additional_site_ids' => 'nullable|array',
            'additional_site_ids.*' => 'exists:sites,id',
            'deadline_date' => 'nullable|date',
            'deadline_reason' => 'nullable|string|max:1000',
            'brief' => 'nullable|array',
            'brief.achieve' => 'nullable|string|max:5000',
            'brief.know_or_do' => 'nullable|string|max:5000',
            'brief.audience' => 'nullable|array',
            'brief.audience.*' => ['string', Rule::in(array_keys(config('content-audiences')))],
            'brief.measure' => 'nullable|string|max:1000',
            'brief.already_exists' => 'nullable|in:yes,no,not_sure',
            'brief.already_exists_detail' => 'nullable|string|max:2000',
            // Pasted from old content, so as long as a draft may be.
            'brief.existing_wording' => 'nullable|string|max:100000',
        ];
    }

    /** What the edit form can change, in a form the audit trail can compare. */
    private function briefSnapshot(ChangeRequest $changeRequest): array
    {
        return [
            'page_title' => $changeRequest->page_title,
            'content_type' => $changeRequest->content_type,
            'site_id' => $changeRequest->site_id,
            'additional_site_ids' => $changeRequest->additionalSites->pluck('id')->sort()->values()->all(),
            'deadline_date' => $changeRequest->deadline_date?->format('Y-m-d'),
            'deadline_reason' => $changeRequest->deadline_reason,
            // Key order is not a change; a JSON column does not keep it anyway.
            'content_brief' => collect($changeRequest->content_brief ?? [])->sortKeys()->all() ?: null,
        ];
    }
}
