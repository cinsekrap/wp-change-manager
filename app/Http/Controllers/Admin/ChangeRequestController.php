<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ClarificationRequested;
use App\Mail\RequestAssigned;
use App\Mail\RequestOnHold;
use App\Mail\RequestStatusChanged;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestItem;
use App\Models\ChangeRequestItemFile;
use App\Models\ChangeRequestStatusLog;
use App\Models\EmailLog;
use App\Models\Site;

use App\Models\User;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChangeRequestController extends Controller
{
    /**
     * Query parameters that make up a view of the list, and so are worth
     * bringing back. Anything else (page, scope, restored) is navigation.
     */
    private const LIST_FILTERS = [
        'search', 'status', 'site_id', 'priority', 'assigned_to', 'date_from', 'date_to',
        'my_requests', 'type', 'overdue', 'approvers', 'replied', 'closed', 'sort', 'direction',
    ];

    public function index(Request $request)
    {
        // The menu's Requests link is the only bare way in, so arriving bare means
        // coming back to the list: bring back the last filters, and say so. Every
        // link inside the list carries at least one parameter (All is scope=all),
        // so choosing "everything" never bounces back to a saved view.
        $filters = array_filter($request->only(self::LIST_FILTERS), fn ($v) => filled($v));

        if ($request->query() === []) {
            $saved = $request->session()->get('requests.list_filters');

            if (is_array($saved) && $saved !== []) {
                return redirect()->route('admin.requests.index', $saved + ['restored' => 1]);
            }
        } elseif ($filters === []) {
            $request->session()->forget('requests.list_filters');
        } else {
            $request->session()->put('requests.list_filters', $filters);
        }

        $query = $this->applyFilters($request, ChangeRequest::with(['site', 'assignee', 'cptType'])->withCount('items')->withCount(['items as items_done_count' => function ($q) {
            $q->where('status', 'done');
        }]));

        // Sorting
        $sortColumn = $request->input('sort');
        $sortDirection = in_array($request->input('direction'), ['asc', 'desc']) ? $request->input('direction') : 'asc';

        if ($sortColumn === 'site') {
            $dir = $sortDirection;
            $query->orderByRaw("(SELECT name FROM sites WHERE sites.id = change_requests.site_id) $dir");
        } elseif ($sortColumn === 'priority') {
            $query->orderByRaw(self::priorityOrder($sortDirection === 'asc'));
        } elseif (in_array($sortColumn, ['reference', 'requester_name', 'status', 'created_at'])) {
            $query->orderBy("change_requests.{$sortColumn}", $sortDirection);
        } else {
            $query->orderByRaw(self::priorityOrder(true))->latest();
        }

        $requests = $query->paginate(25)->withQueryString();
        $sites = Site::orderBy('name')->get();
        $adminUsers = User::admins()->orderBy('name')->get();

        return view('admin.requests.index', compact('requests', 'sites', 'adminUsers'));
    }

    /**
     * Most urgent first, or least. Written as CASE rather than MySQL's FIELD()
     * so the list is orderable on any driver — with FIELD() the whole page was
     * untestable the moment there was a row in it.
     */
    private static function priorityOrder(bool $mostUrgentFirst): string
    {
        $order = $mostUrgentFirst
            ? ['urgent', 'high', 'normal', 'low']
            : ['low', 'normal', 'high', 'urgent'];

        $cases = '';
        foreach ($order as $position => $priority) {
            $cases .= " WHEN '{$priority}' THEN {$position}";
        }

        return "CASE priority{$cases} ELSE ".count($order).' END';
    }

    public function export(Request $request): StreamedResponse
    {
        $query = ChangeRequest::with(['site', 'additionalSites'])->withCount('items');

        // Exporting ticked rows takes exactly those rows, closed ones included;
        // otherwise it is whatever the filters are showing.
        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->whereIn('id', $ids);
        } else {
            $this->applyFilters($request, $query);
        }

        $query->latest();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="change-requests-' . now()->format('Y-m-d') . '.csv"',
        ];

        return new StreamedResponse(function () use ($query) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Reference', 'Type', 'Site', 'All Sites', 'Page or Content', 'CPT',
                'Content Type', 'Public Title', 'Published URL', 'Requester Name',
                'Requester Email', 'Requester Role', 'Status', 'Priority', 'Items Count',
                'Deadline', 'Submitted Date',
            ]);

            $query->chunk(500, function ($rows) use ($handle) {
                foreach ($rows as $row) {
                    fputcsv($handle, [
                        $row->reference,
                        $row->request_type ?? 'change',
                        $row->site->name ?? '',
                        // Content can span sites; the main home alone understates it.
                        $row->allSites()->pluck('name')->join('; '),
                        $row->subjectDescription(),
                        $row->cpt_slug ?? '',
                        $row->content_type ? config("content-types.{$row->content_type}.label", $row->content_type) : '',
                        $row->public_title ?? '',
                        $row->published_url ?? '',
                        $row->requester_name,
                        $row->requester_email,
                        $row->requester_role ?? '',
                        $row->status,
                        $row->priority ?? 'normal',
                        $row->items_count,
                        $row->deadline_date?->format('Y-m-d') ?? '',
                        $row->created_at->format('Y-m-d H:i'),
                    ]);
                }
            });

            fclose($handle);
        }, 200, $headers);
    }

    public function show(ChangeRequest $changeRequest)
    {
        $changeRequest->load(['site', 'items.files', 'notes.user', 'statusLogs.user', 'approvers.recordedByUser', 'decisionLogs', 'assignee', 'approvalOverriddenByUser', 'emailLogs']);

        // Page history only means something for a real page. Every content request
        // shares the placeholder page_url, so this would list all of them as prior
        // requests for the same page.
        $pageHistory = ($changeRequest->isContentRequest() || $changeRequest->isIssue())
            ? collect()
            : ChangeRequest::where('page_url', $changeRequest->page_url)
                ->where('site_id', $changeRequest->site_id)
                ->where('id', '!=', $changeRequest->id)
                ->latest()
                ->take(10)
                ->get();

        $activities = collect();

        foreach ($changeRequest->notes as $note) {
            $activities->push((object) [
                'type' => 'note',
                'date' => $note->created_at,
                'user' => $note->user?->name ?? 'System',
                'note' => $note->note,
            ]);
        }

        foreach ($changeRequest->statusLogs as $log) {
            $activities->push((object) [
                'type' => 'status',
                'date' => $log->created_at,
                'user' => $log->user?->name ?? 'System',
                'old_status' => $log->old_status,
                'new_status' => $log->new_status,
            ]);
        }

        // Every round's answers, from the record made when each was given:
        // the approver rows are reset when the copy changes.
        foreach ($changeRequest->approvalDecisions() as $decision) {
            // The answer's own time is to the second; the record of it, made
            // the moment it was given, is to the microsecond, so it places the
            // answer before the status change and emails it caused. An answer
            // an admin recorded later keeps the time it was given.
            $logged = $decision->logged_at ?? null;
            $activities->push((object) [
                'type' => 'approval',
                'date' => $decision->responded_at,
                'at' => $logged && $logged->format('Y-m-d H:i:s') === $decision->responded_at?->format('Y-m-d H:i:s')
                    ? $logged
                    : $decision->responded_at,
                'user' => \Illuminate\Support\Str::before($decision->name, ' — '),
                'approval_status' => $decision->status,
                'notes' => $decision->notes,
                'content_hash' => $decision->content_hash,
                'recorded_by' => $decision->recorded_by,
            ]);
        }

        if ($changeRequest->approval_overridden) {
            $activities->push((object) [
                'type' => 'override',
                'date' => $changeRequest->approval_overridden_at,
                'user' => $changeRequest->approvalOverriddenByUser->name ?? 'Unknown',
            ]);
        }

        foreach ($changeRequest->emailLogs as $emailLog) {
            $activities->push((object) [
                'type' => 'email',
                'id' => $emailLog->id,
                'date' => $emailLog->created_at,
                'subject' => $emailLog->subject,
                'recipient' => $emailLog->recipient_email,
                'status' => $emailLog->status,
            ]);
        }

        $activities->push((object) [
            'type' => 'created',
            'date' => $changeRequest->created_at,
            'user' => $changeRequest->requester_name,
        ]);

        // In the order things happened. Times are kept to the microsecond, so
        // what one click wrote sorts as it was written. Older entries are only
        // to the second: there an answer goes before what it caused, and the
        // rest keep the order they were gathered in.
        $rank = fn ($a) => match ($a->type) {
            'created' => 0,
            'approval', 'override' => 1,
            default => 2,
        };

        $activities = $activities
            ->values()
            ->map(function ($a, $i) {
                $a->seq = $i;

                return $a;
            })
            ->sort(fn ($x, $y) => [($x->at ?? $x->date)?->format('Y-m-d H:i:s.u'), $rank($x), $x->seq]
                <=> [($y->at ?? $y->date)?->format('Y-m-d H:i:s.u'), $rank($y), $y->seq]);

        $adminUsers = User::admins()->orderBy('name')->get();

        return view('admin.requests.show', compact('changeRequest', 'pageHistory', 'activities', 'adminUsers'));
    }

    /**
     * Tick off, or untick, a website a change across a group has been made
     * on. Removing a website takes it off the request: that website doesn't
     * need the change.
     */
    public function updateGroupWebsite(Request $request, ChangeRequest $changeRequest)
    {
        abort_unless($changeRequest->isAcrossGroup(), 404);

        $validated = $request->validate([
            'site_id' => 'required|integer',
            'action' => 'required|in:applied,not_applied,remove',
        ]);
        $siteId = (int) $validated['site_id'];
        $isMain = $siteId === $changeRequest->site_id;
        $site = $isMain ? $changeRequest->site : $changeRequest->additionalSites()->where('sites.id', $siteId)->first();
        abort_unless($site, 404);

        if ($validated['action'] === 'remove') {
            abort_if($isMain, 422, 'The website the request was made on stays on it.');
            $changeRequest->additionalSites()->detach($siteId);
            $note = "Removed {$site->name}: it doesn't need this change.";
        } else {
            $at = $validated['action'] === 'applied' ? now() : null;
            if ($isMain) {
                $changeRequest->update(['applied_at' => $at]);
            } else {
                $changeRequest->additionalSites()->updateExistingPivot($siteId, ['applied_at' => $at, 'applied_by' => $at ? auth()->id() : null]);
            }
            $note = $at ? "Change made on {$site->name}." : "Marked {$site->name} as not done yet. The website itself wasn't changed.";
        }

        $changeRequest->notes()->create(['user_id' => auth()->id(), 'note' => $note]);

        if (\App\Services\RequestCompletion::finishIfMadeEverywhere($changeRequest)) {
            return redirect()->route('admin.requests.show', $changeRequest)->with('success', $note.' That was the last website, so the request is done and the requester has been told.');
        }

        return redirect()->to(route('admin.requests.show', $changeRequest).'#group-websites')->with('success', $note);
    }

    public function updateStatus(Request $request, ChangeRequest $changeRequest)
    {
        $rules = [
            'status' => 'required|in:' . implode(',', $changeRequest->statusOptions()),
        ];

        if (in_array($request->status, ChangeRequest::REASONED_CLOSING_STATUSES)) {
            $rules['rejection_reason'] = 'required|string|max:2000';
        }

        // A duplicate names the request it duplicates, so the requester can
        // follow that one instead.
        $duplicateOf = null;
        if ($request->status === 'duplicate') {
            $rules['duplicate_of'] = 'required|string|max:50';
        }

        if ($request->status === 'on_hold') {
            $rules['hold_reason'] = 'required|string|max:2000';
        }

        if ($request->status === 'scheduled') {
            $rules['scheduled_date'] = 'required|date|after_or_equal:today';
        }

        $request->validate($rules, [
            'rejection_reason.required' => 'Say why. The reason is emailed to the requester.',
            'duplicate_of.required' => 'Give the reference of the request this duplicates.',
        ]);

        if ($request->status === 'duplicate') {
            $duplicateOf = ChangeRequest::where('reference', strtoupper(trim($request->duplicate_of)))->first();
            if (! $duplicateOf || $duplicateOf->is($changeRequest)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'duplicate_of' => $duplicateOf ? "A request can't duplicate itself." : 'No request has that reference.',
                ]);
            }
        }

        $oldStatus = $changeRequest->status;
        $newStatus = $request->status;

        if ($oldStatus !== $newStatus) {
            // Block moving past "referred" if approvals are outstanding, or for
            // content, until a clinician has signed off this copy
            if (in_array($newStatus, ChangeRequest::POST_REFERRED_STATUSES) && !$changeRequest->canMovePastReferred()) {
                return back()->with('error', 'Cannot move to "'.ChangeRequest::statusLabel($newStatus, $changeRequest->request_type).'" — '
                    .$changeRequest->approvalBlockReason().'.');
            }

            // A change across a group is done once it's been made on every
            // website that has the need.
            if ($newStatus === 'done' && ($waiting = $changeRequest->load('additionalSites')->groupWebsites()->whereNull('applied_at'))->isNotEmpty() && $changeRequest->isAcrossGroup()) {
                return back()->with('error', 'Cannot mark this done until the change is made on every website. Still to do: '
                    .$waiting->map(fn ($row) => $row['site']?->name)->filter()->join(', ').'.');
            }

            $updateData = ['status' => $newStatus];

            if (in_array($newStatus, ChangeRequest::REASONED_CLOSING_STATUSES)) {
                $updateData['rejection_reason'] = $request->rejection_reason;
            } else {
                $updateData['rejection_reason'] = null;
            }

            $updateData['duplicate_of_id'] = $duplicateOf?->id;

            if ($newStatus === 'on_hold') {
                $updateData['hold_reason'] = $request->hold_reason;
            }

            // Record the scheduled date when scheduling; clear it otherwise so
            // un-scheduling restarts the SLA clock.
            $updateData['scheduled_date'] = $newStatus === 'scheduled' ? $request->scheduled_date : null;

            $changeRequest->update($updateData);

            // Mark any unresolved items as not done when closing a request,
            // and clear pending approval tokens so stale links die with it
            if (in_array($newStatus, ChangeRequest::TERMINAL_STATUSES)) {
                $changeRequest->items()->where('status', 'in_progress')->update(['status' => 'not_done']);
                $changeRequest->approvers()->where('status', 'pending')->update(['token' => null]);
            }

            ChangeRequestStatusLog::create([
                'change_request_id' => $changeRequest->id,
                'user_id' => auth()->id(),
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
            ]);

            AuditService::log(
                action: 'status_changed',
                model: $changeRequest,
                description: "Status changed on {$changeRequest->reference}: {$oldStatus} → {$newStatus}",
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => $newStatus],
            );

            // Notify the requester of the status change. Going on hold gets a
            // dedicated email explaining the reason and the paused SLA.
            if ($newStatus === 'on_hold') {
                EmailLog::dispatch($changeRequest->requester_email, new RequestOnHold($changeRequest), $changeRequest);
            } elseif ($newStatus === 'done' && $changeRequest->isContentRequest()) {
                // The email the suggester has been waiting months for: where it landed.
                EmailLog::dispatch($changeRequest->requester_email, new \App\Mail\ContentPublished($changeRequest), $changeRequest);
                $this->notifyWatchers($changeRequest, fn ($w) => new \App\Mail\ContentPublished($changeRequest, $w));
            } else {
                EmailLog::dispatch($changeRequest->requester_email, new RequestStatusChanged($changeRequest, $oldStatus, $newStatus), $changeRequest);
            }

            // Manually approving an access request kicks off training
            if ($newStatus === 'approved' && $changeRequest->isAccessRequest()) {
                ApprovalWorkflowService::startTraining($changeRequest, auth()->id());
            }

            // Completing an access request tells the recipient their access is ready
            if ($newStatus === 'done') {
                ApprovalWorkflowService::notifyAccessGranted($changeRequest);
            }
        }

        return back()->with('success', 'Status updated.');
    }

    public function requestClarification(Request $request, ChangeRequest $changeRequest)
    {
        $validated = $request->validate([
            'clarification_message' => 'required|string|max:2000',
        ]);

        return $this->askRequester($changeRequest, $validated['clarification_message']);
    }

    /**
     * Put a question to the requester: emails them, and holds the request at
     * awaiting_user so the SLA clock is not running while we wait.
     */
    private function askRequester(ChangeRequest $changeRequest, string $message)
    {
        if (!$changeRequest->isActive()) {
            return back()->with('error', 'This request is closed, so nobody can be asked anything about it.');
        }

        // Content the team started itself has no requester, so there is nobody
        // to ask and nothing would ever come back.
        if (blank($changeRequest->requester_email)) {
            return back()->with('error', 'This has no requester to ask. Add it as a note instead.');
        }

        $oldStatus = $changeRequest->status;

        $changeRequest->update([
            'status' => 'awaiting_user',
            'clarification_message' => $message,
            'clarification_requested_at' => now(),
        ]);

        if ($oldStatus !== 'awaiting_user') {
            ChangeRequestStatusLog::create([
                'change_request_id' => $changeRequest->id,
                'user_id' => auth()->id(),
                'old_status' => $oldStatus,
                'new_status' => 'awaiting_user',
            ]);

            AuditService::log(
                action: 'status_changed',
                model: $changeRequest,
                description: "Clarification requested on {$changeRequest->reference}: {$oldStatus} → awaiting_user",
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'awaiting_user'],
            );
        }

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => 'Clarification requested: ' . $message,
        ]);

        EmailLog::dispatch($changeRequest->requester_email, new ClarificationRequested($changeRequest), $changeRequest);

        return back()->with('success', 'Sent to '.$changeRequest->requester_name.'. This request is now waiting on their answer.');
    }

    public function sendTrainingEmail(ChangeRequest $changeRequest)
    {
        abort_unless($changeRequest->isAccessRequest(), 404);

        if ($changeRequest->training_confirmed_at) {
            return back()->with('info', 'Training has already been confirmed.');
        }

        if (!in_array($changeRequest->status, ['approved', 'training'])) {
            return back()->with('error', 'Training emails can only be sent once the request is approved.');
        }

        $resend = (bool) $changeRequest->training_sent_at;

        if (!ApprovalWorkflowService::startTraining($changeRequest, auth()->id())) {
            return back()->with('error', 'Training email could not be sent — check a training video URL is configured for this content type and the request has a recipient email.');
        }

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => ($resend ? 'Training email resent to ' : 'Training email sent to ') . $changeRequest->access_recipient_email . '.',
        ]);

        return back()->with('success', $resend ? 'Training email resent.' : 'Training email sent.');
    }

    /**
     * Something written down about a request.
     *
     * Two kinds, because writing them is the same act with very different
     * consequences: a note is for whoever picks this up next and changes
     * nothing, while a question goes to the requester and stops the clock until
     * they answer.
     */
    public function addNote(Request $request, ChangeRequest $changeRequest)
    {
        $validated = $request->validate([
            'note' => 'required|string|max:5000',
            'kind' => 'nullable|in:note,question',
        ]);

        if (($validated['kind'] ?? 'note') === 'question') {
            return $this->askRequester($changeRequest, $validated['note']);
        }

        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => $validated['note'],
        ]);

        AuditService::log(
            action: 'note_added',
            model: $changeRequest,
            description: "Note added to {$changeRequest->reference}",
        );

        return back()->with('success', 'Note added.');
    }

    public function downloadFile(ChangeRequest $changeRequest, ChangeRequestItemFile $file)
    {
        // A file belongs either to one of this request's line items, or — for a
        // content brief, which has no items — to the request itself.
        $belongsToItem = $changeRequest->items()->pluck('id')->contains($file->change_request_item_id);
        $belongsToRequest = $file->change_request_id === $changeRequest->id;

        if (!$belongsToItem && !$belongsToRequest) {
            abort(404);
        }

        if ($file->purged_at) {
            abort(410, 'File removed after the request was closed.');
        }

        if (!Storage::disk('local')->exists($file->stored_path)) {
            abort(404, 'File not found.');
        }

        return Storage::disk('local')->download($file->stored_path, $file->original_filename);
    }

    public function updateItemStatus(Request $request, ChangeRequest $changeRequest, ChangeRequestItem $item)
    {
        abort_unless($item->change_request_id === $changeRequest->id, 404);

        $request->validate([
            'status' => 'required|in:' . implode(',', ChangeRequestItem::STATUSES),
        ]);

        // Block resolving an item while approvals are outstanding — mirrors the
        // request-level gate in updateStatus() so item-by-item completion can't
        // bypass approval (and trip the auto-complete below).
        if (in_array($request->status, ['done', 'not_done']) && !$changeRequest->canMovePastReferred()) {
            return back()->with('error', 'Cannot resolve items — there are outstanding approvals.');
        }

        $oldItemStatus = $item->status;
        $item->update(['status' => $request->status]);

        // Numbered as the page shows them, from 1. sort_order starts at 0, so
        // history used to name an item one lower than the card it came from.
        $itemNumber = $changeRequest->items()->pluck('id')->search($item->id) + 1;
        $itemName = "Item #{$itemNumber}".($item->content_area ? " ({$item->content_area})" : '');

        $statusLabel = str_replace('_', ' ', $request->status);
        $changeRequest->notes()->create([
            'user_id' => auth()->id(),
            'note' => "{$itemName} marked as {$statusLabel}",
        ]);

        AuditService::log(
            action: 'item_status_changed',
            model: $changeRequest,
            description: "Item #{$itemNumber} on {$changeRequest->reference} changed to {$statusLabel}",
            oldValues: ['item_status' => $oldItemStatus],
            newValues: ['item_status' => $request->status],
        );

        $allResolved = $changeRequest->items()->whereNotIn('status', ['done', 'not_done'])->doesntExist();
        $anythingDone = $changeRequest->items()->where('status', 'done')->exists();

        // Every item turned down is not the same as the work being done: leave
        // the request open and let a person choose Done or Declined, rather
        // than telling the requester their change is complete.
        if ($allResolved && !$anythingDone && $changeRequest->isActive()) {
            return back()->with('success', 'Item status updated. Every item is marked not done, so the request is still open — choose Done or Declined.');
        }

        // Auto-complete the request once every item is resolved and at least
        // one was actually done.
        if ($allResolved && $changeRequest->isActive()) {
            $oldStatus = $changeRequest->status;
            $changeRequest->update(['status' => 'done']);

            ChangeRequestStatusLog::create([
                'change_request_id' => $changeRequest->id,
                'user_id' => auth()->id(),
                'old_status' => $oldStatus,
                'new_status' => 'done',
            ]);

            AuditService::log(
                action: 'status_changed',
                model: $changeRequest,
                description: "Status changed on {$changeRequest->reference}: {$oldStatus} → done (all items complete)",
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'done'],
            );

            EmailLog::dispatch($changeRequest->requester_email, new RequestStatusChanged($changeRequest, $oldStatus, 'done'), $changeRequest);

            ApprovalWorkflowService::notifyAccessGranted($changeRequest);

            return back()->with('success', 'Every item is resolved, so the request is marked as done and '.($changeRequest->requester_name ?: 'the requester').' has been emailed.');
        }

        return back()->with('success', 'Item status updated.');
    }

    public function updatePriority(Request $request, ChangeRequest $changeRequest)
    {
        $request->validate([
            'priority' => 'required|in:' . implode(',', ChangeRequest::PRIORITIES),
        ]);

        $oldPriority = $changeRequest->priority;
        $newPriority = $request->priority;

        if ($oldPriority !== $newPriority) {
            $changeRequest->update(['priority' => $newPriority]);

            $changeRequest->notes()->create([
                'user_id' => auth()->id(),
                'note' => 'Priority changed from ' . ($oldPriority ?: 'normal') . ' to ' . $newPriority,
            ]);

            AuditService::log(
                action: 'priority_changed',
                model: $changeRequest,
                description: "Priority changed on {$changeRequest->reference}: " . ($oldPriority ?: 'normal') . " → {$newPriority}",
                oldValues: ['priority' => $oldPriority ?: 'normal'],
                newValues: ['priority' => $newPriority],
            );
        }

        return back()->with('success', 'Priority updated.');
    }

    public function updateAssignment(Request $request, ChangeRequest $changeRequest)
    {
        $request->validate([
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        $oldAssigneeId = $changeRequest->assigned_to;
        $newAssigneeId = $request->assigned_to ?: null;

        $changeRequest->update(['assigned_to' => $newAssigneeId]);

        // Log assignment change as a note
        if ($newAssigneeId) {
            $assignee = User::find($newAssigneeId);
            $changeRequest->notes()->create([
                'user_id' => auth()->id(),
                'note' => 'Assigned to ' . $assignee->name,
            ]);

            // Send email notification if assigned to someone else
            if ((int) $newAssigneeId !== auth()->id()) {
                EmailLog::dispatch($assignee->email, new RequestAssigned($changeRequest, $assignee), $changeRequest);
            }
            AuditService::log(
                action: 'assigned',
                model: $changeRequest,
                description: "Assigned {$changeRequest->reference} to {$assignee->name}",
                oldValues: ['assigned_to' => $oldAssigneeId],
                newValues: ['assigned_to' => $newAssigneeId],
            );
        } else {
            $changeRequest->notes()->create([
                'user_id' => auth()->id(),
                'note' => 'Unassigned',
            ]);

            AuditService::log(
                action: 'assigned',
                model: $changeRequest,
                description: "Unassigned {$changeRequest->reference}",
                oldValues: ['assigned_to' => $oldAssigneeId],
                newValues: ['assigned_to' => null],
            );
        }

        return back()->with('success', 'Assignment updated.');
    }

    private function applyFilters(Request $request, $query)
    {
        // Open work by default. Choosing statuses outright, or asking for closed
        // requests, shows them; otherwise done and declined crowd out what is live.
        if ($request->filled('status')) {
            $statuses = (array) $request->status;
            $query->whereIn('status', $statuses);
        } elseif (!$request->boolean('closed')) {
            $query->open();
        }

        if (in_array($request->input('type'), ['change', 'content', 'access', 'bug', 'idea'], true)) {
            $query->where('request_type', $request->input('type'));
        }

        if ($request->boolean('overdue')) {
            $query->overdue();
        }

        if ($request->input('approvers') === 'waiting') {
            $query->waitingOnApprover();
        } elseif ($request->input('approvers') === 'slow') {
            $query->waitingOnApprover(now()->subWeekdays(DashboardController::APPROVER_WAIT_WORKING_DAYS));
        }

        if ($request->boolean('replied')) {
            $query->requesterReplied(now()->subDays(DashboardController::REPLIED_WITHIN_DAYS));
        }

        if ($request->filled('site_id')) {
            $siteIds = (array) $request->site_id;
            // Content can be published to sites beyond its main home, so filtering
            // on site_id alone hides it from the very site it appears on.
            $query->where(fn ($q) => $q
                ->whereIn('site_id', $siteIds)
                ->orWhereHas('additionalSites', fn ($sub) => $sub->whereIn('sites.id', $siteIds)));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                  ->orWhere('requester_name', 'like', "%{$search}%")
                  ->orWhere('requester_email', 'like', "%{$search}%")
                  ->orWhere('page_url', 'like', "%{$search}%")
                  // Every content request's page_url is the same placeholder,
                  // so content is only findable by its titles.
                  ->orWhere('page_title', 'like', "%{$search}%")
                  ->orWhere('public_title', 'like', "%{$search}%");
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($request->filled('my_requests')) {
            $query->where('assigned_to', auth()->id());
        }

        if ($request->filled('assigned_to')) {
            if ($request->assigned_to === 'unassigned') {
                $query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', $request->assigned_to);
            }
        }

        if ($request->filled('priority')) {
            $priorities = (array) $request->priority;
            $query->whereIn('priority', $priorities);
        }

        return $query;
    }

    /**
     * Save the draft copy. The model voids any clinical approval bound to the
     * previous version — see ChangeRequest::booted().
     */
    public function updateDraft(Request $request, ChangeRequest $changeRequest)
    {
        abort_unless($changeRequest->isContentRequest(), 404);

        $validated = $request->validate([
            'draft_content' => 'nullable|string|max:100000',
            'fields' => 'nullable|array',
            'void_approval' => 'sometimes|accepted',
        ]);

        // Copy is written either into the page type's own fields or into one box
        // of text. Either way draft_content holds the plain rendering, because
        // clinical approval binds to a hash of it and the reading-age check reads
        // it — so the lock below applies the same to both.
        $structured = $changeRequest->hasStructuredDraft();
        $fields = $structured ? ($validated['fields'] ?? []) : null;

        $new = $structured
            ? ChangeRequest::renderDraftFields($changeRequest->contentFields(), $fields)
            : ($validated['draft_content'] ?? null);

        $unchanged = $new === $changeRequest->draft_content;

        // Approved copy is locked. Changing it needs an explicit acknowledgement
        // that the clinical sign-off is being thrown away — enforced here, not
        // just hidden in the UI, so the guarantee does not depend on the form.
        if ($changeRequest->hasBoundApproval() && !$unchanged && empty($validated['void_approval'])) {
            return back()
                ->withInput()
                ->withErrors(['draft_content' => 'This copy has been clinically approved. Unlock it first if you need to change it — doing so withdraws the approval.']);
        }

        // Anyone who has already responded is asked again once this version is
        // sent — but nothing goes until the designer says so.
        $hadResponses = $changeRequest->approvers()->where('status', '!=', 'pending')->exists();
        $statusBefore = $changeRequest->status;

        $update = ['draft_content' => $new];
        if ($structured) {
            $update['draft_fields'] = $fields;
        }

        $changeRequest->update($update);

        // Those with a live link keep it, and the page behind it shows the copy
        // as it now stands, so they see this version when they open it. Anyone
        // chosen but never emailed has seen no version, so is not named.
        $reading = $changeRequest->approvers()->outForDecision()->get()
            ->map(fn ($a) => $a->displayName());

        if (!$unchanged && !empty($validated['void_approval'])) {
            AuditService::log(
                action: 'draft_unlocked',
                model: $changeRequest,
                description: "Approved copy edited on {$changeRequest->reference}; clinical approval withdrawn",
            );
        }

        if ($unchanged) {
            return back()->with('success', 'No changes to save.');
        }

        $message = 'Draft saved.';

        if ($changeRequest->status !== $statusBefore) {
            $message .= ' It is back to '.ChangeRequest::statusLabel($changeRequest->status, 'content').' and needs clinical sign-off again.';
        }

        if ($reading->isNotEmpty()) {
            $message .= ' '.$reading->join(', ', ' and ').' will see the new version when they open their link.';
        }

        if ($hadResponses) {
            $message .= ' Use Email the copy for approval when it is ready to go back to '
                .($reading->isNotEmpty() ? 'anyone who had already answered.' : 'the approvers.');
        }

        return back()->with('success', $message);
    }

    /**
     * Record where the content went live, one address per site.
     */
    public function updatePublished(Request $request, ChangeRequest $changeRequest)
    {
        abort_unless($changeRequest->isContentRequest(), 404);

        $validated = $request->validate([
            'published' => 'nullable|array',
            'published.*.url' => 'nullable|url|max:2048',
            'published.*.title' => 'nullable|string|max:512',
            'add_site_id' => ['nullable', \Illuminate\Validation\Rule::exists('sites', 'id')->where('is_active', true)],
            'remove_site_id' => 'nullable|integer',
        ]);

        // Where content actually lands is the content designer's call, not the
        // requester's — their step 4 answer is a suggestion, so sites can be
        // added and dropped here.
        if (!empty($validated['add_site_id']) && (int) $validated['add_site_id'] !== $changeRequest->site_id) {
            $changeRequest->additionalSites()->syncWithoutDetaching([(int) $validated['add_site_id']]);
        }

        if (!empty($validated['remove_site_id'])) {
            $changeRequest->additionalSites()->detach((int) $validated['remove_site_id']);
        }

        $changeRequest->load('additionalSites');

        foreach (($validated['published'] ?? []) as $siteId => $row) {
            $siteId = (int) $siteId;

            if ($siteId === $changeRequest->site_id) {
                $changeRequest->update([
                    'published_url' => $row['url'] ?? null,
                    'published_title' => $row['title'] ?? null,
                ]);
                continue;
            }

            if ($changeRequest->additionalSites()->where('sites.id', $siteId)->exists()) {
                $changeRequest->additionalSites()->updateExistingPivot($siteId, [
                    'published_url' => $row['url'] ?? null,
                    'published_title' => $row['title'] ?? null,
                ]);
            }
        }

        // Before approval the card holds only the sites, so say what changed.
        return redirect()
            ->to(route('admin.requests.show', $changeRequest).'#where-it-went-live')
            ->with('success', match (true) {
                !empty($validated['add_site_id']) => 'Site added.',
                !empty($validated['remove_site_id']) => 'Site removed.',
                default => 'Addresses saved.',
            });
    }

    /**
     * Only confirmed watchers are ever emailed, and never the suggester twice.
     */
    private function notifyWatchers(ChangeRequest $changeRequest, callable $mailable): void
    {
        $changeRequest->watchers()->confirmed()->get()
            ->reject(fn ($w) => $w->email === $changeRequest->requester_email)
            // Each watcher gets their own copy so it can carry their unsubscribe link.
            ->each(fn ($w) => EmailLog::dispatch($w->email, $mailable($w), $changeRequest));
    }

    /**
     * The public title — the only title safe to show on the suggestions list.
     * Written by the content designer at scoping, not taken from the requester,
     * whose words were not composed for publication.
     */
    public function updatePublicTitle(Request $request, ChangeRequest $changeRequest)
    {
        abort_unless($changeRequest->isContentRequest(), 404);

        $validated = $request->validate([
            'public_title' => 'nullable|string|max:255',
        ]);

        $changeRequest->update(['public_title' => $validated['public_title'] ?: null]);

        // Back to the Brief tab it was saved from, not the first tab.
        return redirect()->to(route('admin.requests.show', $changeRequest).'#publicTitle')->with('success', $validated['public_title']
            ? 'Public title saved — this suggestion now appears on the public list.'
            : 'Public title cleared — this suggestion no longer appears publicly.');
    }

    /**
     * Remove a watcher. Sign-up is public and unconfirmed rows hold an email
     * address nobody consented to, so an operator has to be able to clear them.
     */
    public function removeWatcher(ChangeRequest $changeRequest, \App\Models\ChangeRequestWatcher $watcher)
    {
        abort_unless($watcher->change_request_id === $changeRequest->id, 404);

        $watcher->delete();

        return back()->with('success', 'Watcher removed.');
    }
}
