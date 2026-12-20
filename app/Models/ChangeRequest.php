<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ChangeRequest extends Model
{
    protected $fillable = [
        'reference', 'request_type', 'site_id', 'page_url', 'page_title', 'cpt_slug',
        'content_type', 'content_brief', 'issue_details', 'duplicate_of_id', 'public_title', 'draft_content', 'draft_fields', 'draft_field_config',
        'published_url', 'published_title', 'applied_at',
        'is_new_page', 'status', 'previous_status', 'priority', 'rejection_reason', 'hold_reason',
        'clarification_message', 'clarification_requested_at',
        'sla_paused_at', 'sla_paused_hours', 'requester_name', 'requester_email',
        'requester_phone', 'requester_role', 'check_answers',
        'access_recipient_name', 'access_recipient_email',
        'training_token', 'training_sent_at', 'training_confirmed_at',
        'deadline_date', 'deadline_reason', 'scheduled_date', 'assigned_to',
        'approval_overridden', 'approval_overridden_by', 'approval_overridden_at', 'sla_breach_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'is_new_page' => 'boolean',
            'check_answers' => 'array',
            'draft_fields' => 'array',
            'draft_field_config' => 'array',
            'content_brief' => 'array',
            'issue_details' => 'array',
            'deadline_date' => 'date',
            'scheduled_date' => 'date',
            'training_sent_at' => 'datetime',
            'training_confirmed_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'clarification_requested_at' => 'datetime',
            'sla_breach_notified_at' => 'datetime',
            'approval_overridden' => 'boolean',
            'approval_overridden_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public const STATUSES = ['suggested', 'scoped', 'in_progress', 'awaiting_approval', 'requested', 'requires_referral', 'referred', 'investigating', 'confirmed', 'planned', 'approved', 'training', 'trained', 'in_development', 'scheduled', 'on_hold', 'awaiting_user', 'done', 'declined', 'cancelled', 'cant_reproduce', 'working_as_intended', 'duplicate'];

    /** What each request type is called in the admin. */
    public const TYPE_LABELS = [
        'change' => 'Change',
        'content' => 'Content',
        'access' => 'Access',
        'bug' => 'Bug report',
        'idea' => 'Idea',
    ];

    public static function typeLabel(?string $type): string
    {
        return self::TYPE_LABELS[$type ?? 'change'] ?? ucfirst((string) $type);
    }

    /** Bug reports and ideas: no approval, no SLA, statuses of their own. */
    public const ISSUE_TYPES = ['bug', 'idea'];

    /** Triage and closing a bug report without fixing it. */
    public const BUG_ONLY_STATUSES = ['investigating', 'confirmed', 'cant_reproduce', 'working_as_intended'];

    /** Ideas go straight from Requested to Planned or Not Planned (declined). */
    public const IDEA_ONLY_STATUSES = ['planned'];

    /** Shared by bugs and ideas, and by nothing else. */
    public const ISSUE_ONLY_STATUSES = ['investigating', 'confirmed', 'planned', 'in_development', 'cant_reproduce', 'working_as_intended', 'duplicate'];

    /**
     * Closing without doing the work. Each needs a reason, which is emailed to
     * the requester: "working as intended" with no explanation reads as being
     * brushed off.
     */
    public const REASONED_CLOSING_STATUSES = ['declined', 'cancelled', 'cant_reproduce', 'working_as_intended', 'duplicate'];

    public const POST_REFERRED_STATUSES = ['approved', 'training', 'trained', 'scheduled', 'done'];

    public const TERMINAL_STATUSES = ['done', 'declined', 'cancelled', 'cant_reproduce', 'working_as_intended', 'duplicate'];

    public const ACCESS_ONLY_STATUSES = ['training', 'trained'];

    public const CHANGE_ONLY_STATUSES = ['scheduled'];

    /**
     * Intake and referral, shared by the change and access lanes. Content has its
     * own equivalents — suggested for intake, awaiting_approval for sign-off, and
     * a named clinical approver rather than a site's — so it never passes through
     * any of these.
     */
    public const REFERRAL_STATUSES = ['requested', 'requires_referral', 'referred'];

    /**
     * The suggestion-and-writing half of the content lifecycle. Deliberately NOT in
     * SLA_PAUSED_STATUSES: content is slow by design, and the reported turnaround
     * should say so rather than flatter it.
     */
    public const CONTENT_ONLY_STATUSES = ['suggested', 'scoped', 'in_progress', 'awaiting_approval'];

    /**
     * Statuses where the ball is out of the team's court entirely, so the SLA
     * clock pauses and the deadline is pushed back by the time spent in them.
     */
    public const SLA_PAUSED_STATUSES = ['on_hold', 'awaiting_user'];

    /**
     * Display names for statuses whose slug doesn't read well on its own.
     * Anything not listed falls back to a humanised slug.
     */
    public const STATUS_LABELS = [
        'requires_referral' => 'Requires Referral',
        'training' => 'Awaiting Training',
        'trained' => 'Training Confirmed',
        'on_hold' => 'On Hold',
        'awaiting_user' => 'Awaiting User',
        'suggested' => 'Suggested',
        'scoped' => 'Sized Up',
        'in_progress' => 'Being Written',
        'awaiting_approval' => 'Awaiting Clinical Approval',
        'in_development' => 'In Development',
        'cant_reproduce' => "Can't Reproduce",
        'working_as_intended' => 'Working as Intended',
    ];

    /**
     * Badge family per status: whose move it is, not which status it is.
     * chip-you: it's with the team. chip-wait: it's waiting on someone else or
     * a date. chip-done: finished. chip-closed: closed without being done.
     * Kept beside the labels so the two cannot drift. Literal class names, so
     * Tailwind's scanner sees them.
     */
    public const STATUS_COLORS = [
        'requested' => 'chip-you',
        'requires_referral' => 'chip-wait',
        'referred' => 'chip-wait',
        'approved' => 'chip-you',
        'training' => 'chip-wait',
        'trained' => 'chip-you',
        'scheduled' => 'chip-wait',
        'on_hold' => 'chip-wait',
        'awaiting_user' => 'chip-wait',
        'done' => 'chip-done',
        'declined' => 'chip-closed',
        'cancelled' => 'chip-closed',
        'investigating' => 'chip-you',
        'confirmed' => 'chip-you',
        'planned' => 'chip-wait',
        'in_development' => 'chip-you',
        'cant_reproduce' => 'chip-closed',
        'working_as_intended' => 'chip-closed',
        'duplicate' => 'chip-closed',
        'suggested' => 'chip-you',
        'scoped' => 'chip-you',
        'in_progress' => 'chip-you',
        'awaiting_approval' => 'chip-wait',
    ];

    public static function statusColor(string $status): string
    {
        return self::STATUS_COLORS[$status] ?? 'chip-plain';
    }

    /**
     * The one place a status gets its name. Pass the request type wherever the
     * status belongs to a specific request: content that is done has gone live,
     * and says so, while changes and access keep "Done".
     */
    public static function statusLabel(string $status, ?string $requestType = null): string
    {
        $byType = [
            'content' => ['done' => 'Live'],
            'bug' => ['done' => 'Fixed'],
            'idea' => ['done' => 'Released', 'declined' => 'Not Planned'],
        ];

        if ($label = $byType[$requestType][$status] ?? null) {
            return $label;
        }

        return self::STATUS_LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    /**
     * The same name in sentence case, for pages the public reads ("Being
     * written", not "Being Written"). The admin keeps statusLabel().
     */
    public static function publicStatusLabel(string $status, ?string $requestType = null): string
    {
        return ucfirst(mb_strtolower(self::statusLabel($status, $requestType)));
    }

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /**
     * The fingerprint clinical approval is bound to. An approval that does not
     * name the text it approved is not a defensible governance trail.
     */
    public function draftContentHash(): ?string
    {
        return $this->draft_content === null ? null : hash('sha256', $this->draft_content);
    }

    /**
     * Is there a live clinical sign-off against exactly this copy?
     *
     * When there is, the draft is locked: a sign-off is a clinician putting their
     * name to a specific text, and changing it should be a deliberate act rather
     * than something discovered after the fact.
     */
    public function hasBoundApproval(): bool
    {
        $hash = $this->draftContentHash();

        if ($hash === null) {
            return false;
        }

        return $this->approvers()
            ->where('status', 'approved')
            ->where('approved_content_hash', $hash)
            ->exists();
    }

    /**
     * Has a clinician signed off exactly this copy? Only then is the draft
     * locked. One is enough: the first clinician to answer decides, and the
     * others are told they are no longer needed. A "no" from whoever answered
     * first sends it back to the designer instead.
     */
    public function isCopySignedOff(): bool
    {
        return $this->hasBoundApproval()
            && ! $this->approvers()->where('status', 'rejected')->exists();
    }

    /**
     * The clinician whose answer decided this copy — whoever approved it, or
     * asked for changes to it — or null while nobody has.
     */
    public function clinicalDecider(): ?ChangeRequestApprover
    {
        $hash = $this->draftContentHash();

        return $this->approvers->first(fn ($a) => $a->status === 'rejected')
            ?? $this->approvers->first(fn ($a) => $a->status === 'approved' && $hash !== null && $a->approved_content_hash === $hash);
    }

    /**
     * Approvals that were given against a different version of the copy. One
     * that names no copy at all — given before there was any, by older
     * versions — doesn't cover this copy either.
     */
    public function staleApprovals()
    {
        $hash = $this->draftContentHash();

        return $this->approvers()
            ->where('status', 'approved')
            ->get()
            ->filter(fn ($a) => $a->approved_content_hash === null || $a->approved_content_hash !== $hash);
    }

    protected static function booted(): void
    {
        // Clinical approval binds to a version of the copy. Editing an approved
        // draft voids the sign-off wherever the edit came from, rather than
        // leaving a record that reads "approved" for text nobody approved.
        //
        // A new version also goes back to whoever turned the last one down —
        // they asked for the change, so they have to see it — and to anyone
        // whose link was withdrawn when that rejection came in. Otherwise one
        // "no" among several "yes"es leaves the request unapprovable for good.
        // Each of them is marked as not yet asked, so "Send for approval" emails
        // them about the new version.
        static::updated(function (self $changeRequest) {
            if (!$changeRequest->wasChanged('draft_content') || !$changeRequest->isContentRequest()) {
                return;
            }

            $stale = $changeRequest->staleApprovals();

            foreach ($stale as $approver) {
                $approver->update([
                    'status' => 'pending',
                    'responded_at' => null,
                    'requested_at' => null,
                    'approved_content_hash' => null,
                    'approved_content_snapshot' => null,
                    'token' => ChangeRequestApprover::generateToken(),
                ]);
            }

            $rejected = $changeRequest->approvers()->where('status', 'rejected')->get();
            foreach ($rejected as $approver) {
                $approver->update([
                    'status' => 'pending',
                    'responded_at' => null,
                    'requested_at' => null,
                    'token' => ChangeRequestApprover::generateToken(),
                ]);
            }

            foreach ($changeRequest->approvers()->where('status', 'pending')->whereNull('token')->get() as $approver) {
                $approver->update(['token' => ChangeRequestApprover::generateToken(), 'requested_at' => null]);
            }

            // A super admin's override let the old copy through without a
            // clinician. It says nothing about this copy, and while it stands
            // the page offers no way to send it — so it goes, as it does when
            // an approver is added.
            $overrideCleared = false;
            if ($changeRequest->approval_overridden) {
                $changeRequest->updateQuietly([
                    'approval_overridden' => false,
                    'approval_overridden_by' => null,
                    'approval_overridden_at' => null,
                ]);
                $changeRequest->notes()->create([
                    'user_id' => auth()->id(),
                    'note' => 'Approval override cleared — the copy changed, so it needs clinical sign-off again.',
                ]);
                $overrideCleared = true;
            }

            $reopened = $stale->isNotEmpty() || $rejected->isNotEmpty() || $overrideCleared;

            // Back to the designer, not to Awaiting Clinical Approval: nothing is
            // sent until they use Send for approval, so nobody is being waited on.
            // Logged like any other move, so "In this stage" and the history
            // say what happened rather than the status changing silently.
            if ($reopened && in_array($changeRequest->status, self::POST_REFERRED_STATUSES)) {
                $oldStatus = $changeRequest->status;
                $changeRequest->update(['status' => 'in_progress']);

                ChangeRequestStatusLog::create([
                    'change_request_id' => $changeRequest->id,
                    'user_id' => auth()->id(),
                    'old_status' => $oldStatus,
                    'new_status' => 'in_progress',
                ]);

                $changeRequest->notes()->create([
                    'user_id' => auth()->id(),
                    'note' => self::COPY_CHANGED_NOTE.' — the clinical approval no longer applies, so it moved from '
                        .self::statusLabel($oldStatus, 'content').' back to Being Written.',
                ]);
            } elseif ($stale->isNotEmpty()) {
                // One clinician's sign-off withdrawn while another is still to
                // answer: the status stays put, but History still says so.
                $changeRequest->notes()->create([
                    'user_id' => auth()->id(),
                    'note' => self::COPY_CHANGED_NOTE.' — '
                        .$stale->map(fn ($a) => $a->displayName())->join(', ', ' and ')
                        .($stale->count() === 1 ? '’s approval no longer applies' : '’s approvals no longer apply')
                        .', so they will be asked again.',
                ]);
            }
        });

        // The wizard shows a typical wait built from completed content requests.
        // Without this it stays stale for up to six hours after each completion —
        // including the first three, when the figure first becomes publishable.
        static::updated(function (self $changeRequest) {
            if ($changeRequest->isContentRequest() && $changeRequest->wasChanged('status')) {
                Cache::forget('content_wait_days');
            }
        });

        // Keep SLA pause bookkeeping in one place so every transition path
        // (status form, bulk actions, public responses) behaves the same.
        static::updating(function (self $changeRequest) {
            if (!$changeRequest->isDirty('status')) {
                return;
            }

            $old = $changeRequest->getOriginal('status');
            $new = $changeRequest->status;
            $wasPaused = in_array($old, self::SLA_PAUSED_STATUSES);
            $isPaused = in_array($new, self::SLA_PAUSED_STATUSES);

            if (!$wasPaused && $isPaused) {
                $changeRequest->sla_paused_at = now();
                $changeRequest->previous_status = $old;
            } elseif ($wasPaused && !$isPaused) {
                if ($changeRequest->sla_paused_at) {
                    $changeRequest->sla_paused_hours += $changeRequest->businessHoursBetween($changeRequest->sla_paused_at, now());
                }
                $changeRequest->sla_paused_at = null;
                $changeRequest->previous_status = null;
            }

            if ($old === 'on_hold' && $new !== 'on_hold') {
                $changeRequest->hold_reason = null;
            }

            if ($old === 'awaiting_user' && $new !== 'awaiting_user') {
                $changeRequest->clarification_message = null;
                $changeRequest->clarification_requested_at = null;
            }
        });
    }

    /** How the history records an edit that voided a sign-off. */
    public const COPY_CHANGED_NOTE = 'Copy changed after sign-off';

    public static function generateReference(): string
    {
        return DB::transaction(function () {
            $today = now()->format('Ymd');
            $prefix = "WCR-{$today}-";

            $count = static::where('reference', 'like', "{$prefix}%")->lockForUpdate()->count();

            return $prefix . str_pad($count + 1, 3, '0', STR_PAD_LEFT);
        });
    }

    public static function generateTrainingToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function isAccessRequest(): bool
    {
        return $this->request_type === 'access';
    }

    /** A finished blog post, sent for the content designer to publish. */
    public function isBlogPost(): bool
    {
        return $this->isContentRequest() && $this->content_type === 'blog_post';
    }

    /**
     * A blog post needs no clinical sign-off to go live. If the content designer
     * chooses to send one to a clinician anyway, it waits for their answer like
     * any other content: asking would mean nothing otherwise.
     */
    public function skipsClinicalSignOff(): bool
    {
        return $this->isBlogPost() && ! $this->approvers()->exists();
    }

    /** A bug report or an idea for one of the websites. */
    public function isIssue(): bool
    {
        return in_array($this->request_type, self::ISSUE_TYPES, true);
    }

    public function isBug(): bool
    {
        return $this->request_type === 'bug';
    }

    public function isIdea(): bool
    {
        return $this->request_type === 'idea';
    }

    /** What the issue form recorded for one question, or null. */
    public function issueDetail(string $key): mixed
    {
        $value = ($this->issue_details ?? [])[$key] ?? null;

        return $value === '' ? null : $value;
    }

    /** The page a bug or idea is about, or null when it is the whole site. */
    public function issuePageUrl(): ?string
    {
        return $this->isIssue() && $this->page_url !== self::WHOLE_SITE ? $this->page_url : null;
    }

    /** page_url for a bug or idea about the whole site rather than one page. */
    public const WHOLE_SITE = 'whole-site';

    /** The request a bug or idea was closed as a duplicate of. */
    public function duplicateOf()
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    /**
     * A human description of what this request is about, for emails and views.
     *
     * Content requests have no page: page_url is the placeholder 'new-content' and
     * page_title is null, which rendered as "New page:" followed by nothing in ten
     * email templates.
     */
    public function subjectDescription(): string
    {
        if ($this->isAccessRequest()) {
            return $this->cptType->name ?? $this->cpt_slug;
        }

        if ($this->isIssue()) {
            return $this->issueDetail('summary') ?: ($this->isBug() ? 'Bug report' : 'Idea');
        }

        if ($this->isContentRequest()) {
            // page_title is the working title on content the team started itself;
            // without it there is only the generic type label to go on.
            return $this->public_title
                ?: $this->page_title
                ?: config("content-types.{$this->content_type}.label", 'New content');
        }

        return $this->page_title ?: $this->page_url;
    }

    /**
     * The page type this content will become, if its kind has one.
     */
    public function contentCptType(): ?CptType
    {
        if (! $this->isContentRequest() || ! $this->content_type) {
            return null;
        }

        return CptType::forContentKind($this->content_type);
    }

    /**
     * The fields this content is written into.
     *
     * Empty when the kind has no page type, or the page type has no fields
     * configured — in which case the copy is one box of text, as it was before.
     * A draft written before its page type's sections changed keeps the
     * sections it was written in.
     */
    public function contentFields(): array
    {
        if ($this->draft_field_config) {
            return $this->draft_field_config;
        }

        return $this->contentCptType()?->form_config['content_areas'] ?? [];
    }

    public function hasStructuredDraft(): bool
    {
        return $this->contentFields() !== [];
    }

    /**
     * Copy written as one box of text that has not yet been put into the fields.
     *
     * Drafts written before their kind had a page type are like this, and so is
     * copy the create form saved that was not moved to the brief. The fields open
     * empty over it, so unless the editor shows it, it is invisible — and saving
     * the empty fields would replace it.
     */
    public function hasUnplacedDraft(): bool
    {
        return $this->hasStructuredDraft()
            && blank($this->draft_fields)
            && filled($this->draft_content);
    }

    /**
     * The field unplaced copy opens in: the first one that takes prose.
     *
     * Null when there is none — a single-line or date input would flatten it.
     */
    public function unplacedDraftField(): ?string
    {
        if (! $this->hasUnplacedDraft()) {
            return null;
        }

        $field = collect($this->contentFields())->first(
            fn (array $field) => empty($field['sub_fields'])
                && ! in_array($field['type'] ?? 'text', ['text', 'date', 'file'], true)
        );

        return $field['name'] ?? null;
    }

    /**
     * The fields rendered as plain text.
     *
     * Clinical approval binds to a hash of draft_content and the reading-age
     * check reads it, so structured copy is written down here as well. Field
     * names are included because a heading changing is a change to the copy.
     */
    public static function renderDraftFields(array $fields, array $values): string
    {
        $out = [];

        foreach ($fields as $field) {
            $name = $field['name'] ?? '';
            $entries = $values[$name] ?? null;

            foreach (self::normaliseFieldValue($entries) as $entry) {
                $body = is_array($entry)
                    ? self::orderSubFields($entry, $field['sub_fields'] ?? [])
                        ->map(fn ($v, $k) => trim("{$k}: {$v}"))->implode("\n")
                    : trim((string) $entry);

                if ($body !== '') {
                    $out[] = trim($name."\n".$body);
                }
            }
        }

        return implode("\n\n", $out);
    }

    /**
     * Sub-fields in the order they were configured, not the order they came back.
     *
     * A MySQL JSON column does not keep key order, so reading them out of the
     * stored value puts them in an order nobody chose — and this text is what
     * clinical approval is taken over.
     */
    public static function orderSubFields(array $entry, array $subFields): \Illuminate\Support\Collection
    {
        if ($subFields === []) {
            return collect($entry)->filter(fn ($v) => filled($v));
        }

        return collect($subFields)
            ->pluck('name')
            ->mapWithKeys(fn ($name) => [$name => $entry[$name] ?? null])
            ->filter(fn ($v) => filled($v));
    }

    /** A field holds one value, or several when it repeats. */
    private static function normaliseFieldValue(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        // A repeatable field arrives as a list; a plain one as a string, and a
        // group of sub-fields as a single associative array.
        if (is_array($value) && array_is_list($value)) {
            return $value;
        }

        return [$value];
    }

    public function isContentRequest(): bool
    {
        return $this->request_type === 'content';
    }

    /**
     * Statuses applicable to this request's type: access requests can't be
     * scheduled, change requests don't go through training.
     */
    public function statusOptions(): array
    {
        // Bugs and ideas have no approval step, so nothing to refer or approve.
        $issueExcluded = array_merge(
            self::ACCESS_ONLY_STATUSES,
            self::CONTENT_ONLY_STATUSES,
            ['requires_referral', 'referred', 'approved'],
        );

        $excluded = match (true) {
            $this->isAccessRequest() => array_merge(self::CHANGE_ONLY_STATUSES, self::CONTENT_ONLY_STATUSES, self::ISSUE_ONLY_STATUSES),
            // Content requests do get scheduled — they skip the access training
            // states, and the change lane's intake and referral path.
            $this->isContentRequest() => array_merge(self::ACCESS_ONLY_STATUSES, self::REFERRAL_STATUSES, self::ISSUE_ONLY_STATUSES),
            // A bug is closed as can't reproduce or working as intended, not
            // declined; an idea that won't happen is Not Planned (declined).
            $this->isBug() => array_merge($issueExcluded, self::IDEA_ONLY_STATUSES, ['declined']),
            $this->isIdea() => array_merge($issueExcluded, self::BUG_ONLY_STATUSES),
            default => array_merge(self::ACCESS_ONLY_STATUSES, self::CONTENT_ONLY_STATUSES, self::ISSUE_ONLY_STATUSES),
        };

        // Waiting on the requester is reached by sending them a question, which
        // tells them what we need. Picking it as a bare status sent a generic
        // email asking nothing.
        $excluded[] = 'awaiting_user';

        // A blog post with no clinician asked has no sign-off to wait for or give.
        if ($this->skipsClinicalSignOff()) {
            array_push($excluded, 'awaiting_approval', 'approved');
        }

        // Whatever it is on right now stays in the list even when excluded. A
        // request left in a status this lane no longer offers would otherwise
        // show a different option as selected, and Update would move it without
        // anyone meaning to.
        return array_values(array_filter(
            self::STATUSES,
            fn ($status) => !in_array($status, $excluded) || $status === $this->status,
        ));
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * The main home plus every additional site, in that order.
     */
    public function allSites()
    {
        $sites = collect();
        if ($this->site) {
            $sites->push($this->site);
        }

        return $sites->concat($this->additionalSites)->unique('id')->values();
    }

    /**
     * Where this content went live on a given site, if it has.
     */
    public function publishedFor(int $siteId): array
    {
        if ($siteId === $this->site_id) {
            return [
                'published_url' => $this->published_url,
                'published_title' => $this->published_title,
            ];
        }

        $site = $this->additionalSites->firstWhere('id', $siteId);

        return [
            'published_url' => $site?->pivot?->published_url,
            'published_title' => $site?->pivot?->published_title,
        ];
    }

    /**
     * Additional sites this content is published to. The main home stays on site_id.
     */
    /** New content drafted into WordPress by the connector, one per website. */
    public function wordpressDrafts()
    {
        return $this->hasMany(WordpressDraft::class);
    }

    /** Differences the drift check found that this request was opened to fix. */
    public function driftFindings()
    {
        return $this->hasMany(SharedDriftFinding::class);
    }

    /** Opened by the weekly drift check rather than by a person. */
    public function isFromDriftCheck(): bool
    {
        return $this->requester_name === \App\Services\DriftTickets::REQUESTER && ! $this->requester_email;
    }

    /**
     * Approved by the drift check itself: it copies wording already live, and
     * approved, on the group's other websites. Not once anyone edits it or
     * sends it to approvers.
     */
    public function isPreApprovedByDriftCheck(): bool
    {
        return $this->isFromDriftCheck() && $this->approvers->isEmpty()
            && in_array($this->status, ['approved', 'scheduled', 'done'], true);
    }

    public function additionalSites()
    {
        return $this->belongsToMany(Site::class, 'change_request_sites')
            ->withPivot(['page_url', 'published_url', 'published_title', 'applied_at', 'applied_by'])
            ->withTimestamps();
    }

    /**
     * A change to a shared need, made on the other websites in its group that
     * have it. Each of those carries its own address for the need.
     */
    public function isAcrossGroup(): bool
    {
        if ($this->isContentRequest()) {
            return false;
        }

        return $this->relationLoaded('additionalSites')
            ? $this->additionalSites->contains(fn ($site) => $site->pivot->page_url)
            : $this->additionalSites()->whereNotNull('change_request_sites.page_url')->exists();
    }

    /**
     * Every website a change across a group is made on, main one first, with
     * its address and whether the team has made it there yet.
     *
     * @return \Illuminate\Support\Collection<int, array{site: Site, page_url: string, applied_at: ?\Illuminate\Support\Carbon}>
     */
    public function groupWebsites(): \Illuminate\Support\Collection
    {
        $rows = collect([[
            'site' => $this->site,
            'page_url' => $this->page_url,
            'applied_at' => $this->applied_at,
        ]]);

        return $rows->concat($this->additionalSites
            ->filter(fn ($site) => $site->pivot->page_url)
            ->map(fn ($site) => [
                'site' => $site,
                'page_url' => $site->pivot->page_url,
                'applied_at' => $site->pivot->applied_at ? \Illuminate\Support\Carbon::parse($site->pivot->applied_at) : null,
            ]))->values();
    }

    public function cptType()
    {
        return $this->belongsTo(CptType::class, 'cpt_slug', 'slug');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function items()
    {
        return $this->hasMany(ChangeRequestItem::class)->orderBy('sort_order');
    }

    public function notes()
    {
        return $this->hasMany(ChangeRequestNote::class)->orderBy('created_at')->orderBy('id');
    }

    public function statusLogs()
    {
        return $this->hasMany(ChangeRequestStatusLog::class)->orderBy('created_at')->orderBy('id');
    }

    public function approvers()
    {
        return $this->hasMany(ChangeRequestApprover::class)->orderBy('created_at');
    }

    /** How the audit log names an approver's answer. */
    public const DECISION_ACTION = 'approval_decision';

    /**
     * Every approver answer, written to the audit log at the moment it was
     * given. See approvalDecisions().
     */
    public function decisionLogs()
    {
        return $this->morphMany(AuditLog::class, 'auditable')
            ->where('action', self::DECISION_ACTION)
            ->orderBy('id');
    }

    /**
     * Every answer an approver has given, round by round. An approver's row
     * holds only their latest answer and is reset when the copy changes, so it
     * cannot say who approved an earlier version. Each answer is logged as it
     * is given; rows answered before that logging existed are read as they
     * stand.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function approvalDecisions(): \Illuminate\Support\Collection
    {
        $logged = $this->decisionLogs->map(function (AuditLog $log) {
            $v = $log->new_values ?? [];

            return (object) [
                'approver_id' => $v['approver_id'] ?? null,
                'name' => $v['approver_name'] ?? 'An approver',
                'status' => $v['decision'] ?? 'approved',
                'notes' => $v['notes'] ?? null,
                'content_hash' => $v['approved_content_hash'] ?? null,
                'asked_at' => isset($v['asked_at']) ? Carbon::parse($v['asked_at']) : null,
                'responded_at' => isset($v['responded_at']) ? Carbon::parse($v['responded_at']) : $log->created_at,
                'logged_at' => $log->created_at,
                'recorded_by' => $v['recorded_by'] ?? null,
            ];
        });

        $logs = $logged->pluck('approver_id')->filter()->all();

        $legacy = $this->approvers
            ->filter(fn (ChangeRequestApprover $a) => ! $a->isPending() && ! in_array($a->id, $logs, true))
            ->map(fn (ChangeRequestApprover $a) => (object) [
                'approver_id' => $a->id,
                'name' => $a->name,
                'status' => $a->status,
                'notes' => $a->notes,
                'content_hash' => $a->approved_content_hash,
                'asked_at' => $a->requested_at ?? $a->created_at,
                'responded_at' => $a->responded_at ?? $a->updated_at,
                'logged_at' => null,
                'recorded_by' => $a->recorded_by ? ($a->recordedByUser->name ?? 'an admin') : null,
            ]);

        return $logged->concat($legacy)->sortBy('responded_at')->values();
    }

    /**
     * Files attached to the request itself rather than to a line item — how a
     * content brief carries the leaflet or document it is talking about.
     */
    public function files()
    {
        return $this->hasMany(ChangeRequestItemFile::class)->orderBy('created_at');
    }

    public function watchers()
    {
        return $this->hasMany(ChangeRequestWatcher::class);
    }

    public function emailLogs()
    {
        return $this->hasMany(EmailLog::class)->orderBy('created_at')->orderBy('id');
    }

    public function approvalOverriddenByUser()
    {
        return $this->belongsTo(User::class, 'approval_overridden_by');
    }

    public function approvalsComplete(): bool
    {
        $approvers = $this->approvers;
        if ($approvers->isEmpty()) {
            return true;
        }

        // All ungrouped approvers must have responded
        if ($approvers->whereNull('group')->contains(fn($a) => $a->status === 'pending')) {
            return false;
        }

        // Each group must have at least one response
        foreach ($approvers->whereNotNull('group')->groupBy('group') as $members) {
            if ($members->every(fn($a) => $a->status === 'pending')) {
                return false;
            }
        }

        return true;
    }

    public function approvalsAllApproved(): bool
    {
        $approvers = $this->approvers;
        if ($approvers->isEmpty()) {
            return true;
        }

        // All ungrouped approvers must be approved
        if ($approvers->whereNull('group')->contains(fn($a) => $a->status !== 'approved')) {
            return false;
        }

        // Each group must have at least one approved member
        foreach ($approvers->whereNotNull('group')->groupBy('group') as $members) {
            if (!$members->contains(fn($a) => $a->status === 'approved')) {
                return false;
            }
        }

        return true;
    }

    public function canMovePastReferred(): bool
    {
        if ($this->approval_overridden) {
            return true;
        }

        if ($this->skipsClinicalSignOff()) {
            return true;
        }

        // Content can't be approved, scheduled or go live until a clinician has
        // signed off the copy as it stands. With nobody asked, approvals are
        // "complete" in the change lane's sense, which here would mean no
        // clinician ever saw it.
        if ($this->isContentRequest()) {
            return $this->isCopySignedOff();
        }

        return $this->approvalsAllApproved();
    }

    /**
     * Why the request can't yet move to approved or beyond, in words that
     * read after a status name. Null when it can.
     */
    public function approvalBlockReason(): ?string
    {
        if ($this->canMovePastReferred()) {
            return null;
        }

        // On content, only a clinician who has been sent the copy is being
        // waited on; one chosen but not yet emailed is the designer's move.
        $pending = $this->isContentRequest()
            ? $this->approvers->filter(fn (ChangeRequestApprover $a) => $a->isOutForDecision())->count()
            : $this->approvers->where('status', 'pending')->count();

        if ($pending > 0) {
            return 'waiting on '.$pending.' '.str('approver')->plural($pending);
        }

        if ($this->isContentRequest()) {
            return match (true) {
                $this->approvers->isEmpty() => 'needs a clinical approver',
                $this->approvers->contains(fn (ChangeRequestApprover $a) => $a->awaitingEmail()) => 'needs the copy emailed for approval',
                default => 'needs clinical sign-off on this version',
            };
        }

        return 'approvals not complete';
    }

    /**
     * What the clinicians said last round, kept in sight while the revision is
     * written. Revising the copy resets their rows for the next round — the
     * notes stay, the answer and its date go — so this lasts until the new
     * version is emailed to them. The date comes from the logged decision
     * that carried those notes, or for older answers from the history note
     * made when they asked for changes.
     *
     * @return \Illuminate\Support\Collection<int, array{approver: ChangeRequestApprover, date: ?Carbon}>
     */
    public function lastRoundFeedback()
    {
        $decisions = $this->approvalDecisions();

        return $this->approvers
            ->filter(fn (ChangeRequestApprover $a) => $a->isPending() && $a->requested_at === null && filled($a->notes))
            ->map(fn (ChangeRequestApprover $a) => [
                'approver' => $a,
                'date' => $decisions->last(fn ($d) => $d->approver_id === $a->id && $d->notes === $a->notes)?->responded_at
                    // Only a note carrying these same words dates an older
                    // answer; notes left with an approval have no such note.
                    ?? $this->notes->last(fn (ChangeRequestNote $n) => str_contains($n->note, $a->notes)
                        && (str_starts_with($n->note, 'Asked for changes: '.$a->displayName())
                            || str_starts_with($n->note, 'Clinical approval not given by '.$a->name)))?->created_at,
            ])
            ->values();
    }

    public function hasPendingApprovers(): bool
    {
        $approvers = $this->approvers;

        if ($approvers->where('group', null)->where('status', 'pending')->isNotEmpty()) {
            return true;
        }

        foreach ($approvers->whereNotNull('group')->groupBy('group') as $members) {
            $hasPending = $members->contains(fn($a) => $a->status === 'pending');
            $hasResponse = $members->contains(fn($a) => $a->status !== 'pending');
            if ($hasPending && !$hasResponse) {
                return true;
            }
        }

        return false;
    }

    public function groupSatisfied(string $group): bool
    {
        return $this->approvers()->where('group', $group)->where('status', 'approved')->exists();
    }

    public function pendingGroupMembers(string $group)
    {
        return $this->approvers()->where('group', $group)->where('status', 'pending')->get();
    }

    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /** Not done, declined or cancelled. */
    public function scopeOpen($query)
    {
        return $query->whereNotIn('change_requests.status', self::TERMINAL_STATUSES);
    }

    /**
     * Past the SLA deadline today.
     *
     * The deadline counts working days and time spent paused, which SQL cannot
     * work out the same way on both drivers, so open requests are checked here
     * and matched by id. Content is left out: it is slow by design, and the
     * change lane's clock would mark every piece of it overdue.
     */
    public function scopeOverdue($query)
    {
        $ids = static::query()
            ->open()
            ->whereIn('request_type', self::SLA_TYPES)
            ->get(['id', 'request_type', 'status', 'priority', 'created_at', 'sla_paused_hours'])
            ->filter(fn (self $cr) => $cr->isOverSla())
            ->pluck('id');

        return $query->whereIn('change_requests.id', $ids);
    }

    /**
     * Open and waiting on at least one approver who is out for a decision:
     * emailed, holding a live link, and not yet answered (see
     * ChangeRequestApprover::isOutForDecision). Someone chosen but never
     * emailed is not being waited on. A grouped approver stops counting once
     * anyone in their group has answered, as in hasPendingApprovers(), and an
     * overridden request is waiting on nobody.
     *
     * With $askedBefore, only requests where one of those approvers was asked
     * before then.
     */
    public function scopeWaitingOnApprover($query, ?Carbon $askedBefore = null)
    {
        $waiting = fn ($q) => $q->outForDecision()
            ->when($askedBefore, fn ($q) => $q->where('change_request_approvers.requested_at', '<', $askedBefore))
            ->where(fn ($g) => $g->whereNull('change_request_approvers.group')
                ->orWhereNotExists(fn ($answered) => $answered->selectRaw('1')
                    ->from('change_request_approvers as answered')
                    ->whereColumn('answered.change_request_id', 'change_request_approvers.change_request_id')
                    ->whereColumn('answered.group', 'change_request_approvers.group')
                    ->where('answered.status', '!=', 'pending')));

        return $query->open()
            ->where('change_requests.approval_overridden', false)
            ->whereHas('approvers', $waiting);
    }

    /**
     * The requester has answered a question since $since and the request is
     * back with the team. The public response form logs their answer as a move
     * out of awaiting_user with no user; a team member's move has one.
     */
    public function scopeRequesterReplied($query, Carbon $since)
    {
        return $query->open()
            ->where('change_requests.status', '!=', 'awaiting_user')
            ->whereHas('statusLogs', fn ($log) => $log
                ->where('old_status', 'awaiting_user')
                ->whereNull('user_id')
                ->where('created_at', '>=', $since));
    }

    // ---- SLA helpers ----

    /**
     * Return the SLA hours for this request's priority.
     * Checks admin-configured settings first, then falls back to config/sla.php.
     */
    public function slaHours(): int
    {
        $priority = $this->priority ?: 'normal';
        $settingValue = Setting::get("sla_{$priority}");

        if ($settingValue !== null && $settingValue !== '') {
            return (int) $settingValue;
        }

        return (int) config("sla.{$priority}", 40);
    }

    /**
     * Calculate the SLA deadline by adding business hours (Mon-Fri, 8h/day) to created_at.
     * Time spent in an SLA-paused status (accumulated in sla_paused_hours)
     * extends the deadline by the same amount.
     */
    public function slaDeadline(): Carbon
    {
        $hours = $this->slaHours() + (int) $this->sla_paused_hours;
        $fullDays = intdiv($hours, 8);
        $remainingHours = $hours % 8;

        $date = $this->created_at->copy()->startOfDay();

        // Add full business days
        $added = 0;
        while ($added < $fullDays) {
            $date->addDay();
            if ($date->isWeekday()) {
                $added++;
            }
        }

        // Add remaining hours
        if ($remainingHours > 0) {
            $date->addDay();
            while (!$date->isWeekday()) {
                $date->addDay();
            }
            // Set to 9am + remaining hours
            $date->setTime(9 + $remainingHours, 0, 0);
        } else {
            // End of the last business day (17:00)
            $date->setTime(17, 0, 0);
        }

        return $date;
    }

    /**
     * Whether the SLA clock has been stopped. Scheduling a request to an
     * agreed date counts as meeting the SLA, so it no longer accrues time.
     * Likewise while awaiting training confirmation — the ball is with the
     * access recipient, not the team — and while in an SLA-paused status.
     */
    public function slaStopped(): bool
    {
        return in_array($this->status, array_merge(['scheduled', 'training'], self::SLA_PAUSED_STATUSES));
    }

    /** How the history records the SLA-breach email to the requester. */
    public const SLA_BREACH_NOTE = 'Requester told the SLA has passed while waiting for approval';

    /**
     * Past its SLA only because it is waiting on approval: the team can't
     * start until someone who has actually been asked answers. Content has no
     * SLA, and an override means nobody is being waited on.
     */
    public function isPastSlaAwaitingApproval(): bool
    {
        return $this->hasSla()
            && in_array($this->status, ['requires_referral', 'referred'], true)
            && ! $this->approval_overridden
            && $this->approvers()->outForDecision()->exists()
            && $this->isOverSla();
    }

    /**
     * Check if this request is overdue (past SLA deadline).
     */
    public function isOverSla(): bool
    {
        if ($this->slaStopped()) {
            return false;
        }

        return now()->greaterThan($this->slaDeadline());
    }

    /**
     * Get the SLA status: 'on_track', 'at_risk', or 'overdue'.
     */
    public function slaStatus(): string
    {
        $deadline = $this->slaDeadline();
        $now = now();

        if ($now->greaterThan($deadline)) {
            return 'overdue';
        }

        // At risk = within 20% of the total SLA time remaining
        $totalSeconds = $this->created_at->diffInSeconds($deadline);
        $remainingSeconds = $now->diffInSeconds($deadline);
        $threshold = $totalSeconds * 0.20;

        if ($remainingSeconds <= $threshold) {
            return 'at_risk';
        }

        return 'on_track';
    }

    /**
     * Get the remaining or overdue business hours for SLA display.
     * Returns positive for remaining, negative for overdue.
     */
    public function slaRemainingHours(): int
    {
        $deadline = $this->slaDeadline();
        $now = now();

        if ($now->greaterThan($deadline)) {
            // Count business hours overdue
            return -$this->countBusinessHours($deadline, $now);
        }

        return $this->countBusinessHours($now, $deadline);
    }

    /**
     * Whether the turnaround clock applies. Content is slow by design and is
     * judged by its needed-by date and how long it has sat in a stage, so a
     * change-lane countdown on it would only ever end in "Overdue".
     */
    public function hasSla(): bool
    {
        return in_array($this->request_type ?? 'change', self::SLA_TYPES, true);
    }

    /**
     * The request types with a turnaround clock. Content is slow by design;
     * bugs and ideas go into planned releases, so a countdown means nothing.
     */
    public const SLA_TYPES = ['change', 'access'];

    /**
     * Working days until the SLA deadline: positive before it, 0 on the day,
     * negative once past it. The deadline is counted in 8-hour days, so this
     * is the honest unit — "8 hours" really meant one working day.
     */
    public function slaWorkingDaysLeft(): int
    {
        $deadline = $this->slaDeadline();
        $now = now();

        if ($now->greaterThan($deadline)) {
            return -intdiv($this->businessHoursBetween($deadline, $now), 8);
        }

        return intdiv($this->businessHoursBetween($now, $deadline), 8);
    }

    /**
     * Why the clock is stopped, for display, or null while it runs. The status
     * alone isn't enough: every pause used to read "Scheduled".
     */
    public function slaPausedLabel(): ?string
    {
        if (! $this->slaStopped()) {
            return null;
        }

        return match ($this->status) {
            'awaiting_user' => 'Paused: waiting on requester'
                .(($since = $this->clarification_requested_at ?? $this->sla_paused_at) ? ' since '.$since->format('j M') : ''),
            'on_hold' => 'Paused: on hold',
            'scheduled' => 'Paused: scheduled'.($this->scheduled_date ? ' for '.$this->scheduled_date->format('j M') : ''),
            'training' => 'Paused: waiting on training confirmation',
            default => 'Paused',
        };
    }

    /**
     * The SLA as people read it: a state for colour, a short line for the chip,
     * and the working-day detail behind it. Null when there is nothing to
     * show — closed, or a lane without an SLA.
     *
     * @return array{state: string, text: string, detail: ?string}|null
     */
    public function slaSummary(): ?array
    {
        if (! $this->isActive() || ! $this->hasSla()) {
            return null;
        }

        if ($paused = $this->slaPausedLabel()) {
            return ['state' => 'paused', 'text' => $paused, 'detail' => null];
        }

        $state = $this->slaStatus();
        $due = $this->slaDeadline();
        $days = $this->slaWorkingDaysLeft();
        $workingDays = fn (int $n) => $n.' working '.($n === 1 ? 'day' : 'days');

        if ($state === 'overdue') {
            return [
                'state' => $state,
                'text' => $days === 0 ? 'Overdue today' : 'Overdue by '.$workingDays(-$days),
                'detail' => 'was due '.$due->format('D j M'),
            ];
        }

        return [
            'state' => $state,
            'text' => $days === 0 ? 'Due today' : 'Due '.$due->format('D j M'),
            'detail' => $days === 0 ? null : $workingDays($days).' left',
        ];
    }

    /**
     * Whole days since the request entered its current status — the measure
     * that means something on content, where there is no SLA to count down.
     */
    public function daysInCurrentStage(): int
    {
        $since = $this->statusLogs->where('new_status', $this->status)->last()?->created_at
            ?? $this->created_at;

        return (int) floor($since->diffInDays(now()));
    }

    /**
     * Count approximate business hours between two dates.
     * Uses simple weekday counting x 8 hours per day.
     */
    private function countBusinessHours(Carbon $from, Carbon $to): int
    {
        $days = 0;
        $current = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        while ($current->lt($end)) {
            $current->addDay();
            if ($current->isWeekday()) {
                $days++;
            }
        }

        return max($days * 8, 1);
    }

    /**
     * Business hours between two dates without the display floor of 1 —
     * a pause that starts and ends the same day adds nothing to the SLA.
     */
    public function businessHoursBetween(Carbon $from, Carbon $to): int
    {
        $days = 0;
        $current = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        while ($current->lt($end)) {
            $current->addDay();
            if ($current->isWeekday()) {
                $days++;
            }
        }

        return $days * 8;
    }

    /**
     * Whether this request is in an active (non-terminal) status.
     */
    public function isActive(): bool
    {
        return !in_array($this->status, self::TERMINAL_STATUSES);
    }
}
