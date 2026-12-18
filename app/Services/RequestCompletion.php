<?php

namespace App\Services;

use App\Mail\RequestStatusChanged;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusLog;
use App\Models\EmailLog;

/**
 * An approved change is done once it's been made on every website it's for:
 * nobody needs to say so. Websites are ticked off by the WordPress connector
 * as changes are made, or by the team on the request page.
 */
class RequestCompletion
{
    public static function finishIfMadeEverywhere(ChangeRequest $request): bool
    {
        $request->refresh()->load(['site', 'additionalSites']);

        if (! in_array($request->status, WordpressConnector::STATUSES_TO_MAKE, true)
            || $request->isContentRequest() || $request->isIssue() || $request->isAccessRequest()) {
            return false;
        }

        if ($request->groupWebsites()->contains(fn ($row) => $row['applied_at'] === null)) {
            return false;
        }

        $oldStatus = $request->status;
        $request->update(['status' => 'done', 'scheduled_date' => null]);
        // Every website has it, so every change still open was made too.
        $request->items()->where('status', 'in_progress')->update(['status' => 'done']);
        $request->approvers()->where('status', 'pending')->update(['token' => null]);

        ChangeRequestStatusLog::create([
            'change_request_id' => $request->id,
            'user_id' => null,
            'old_status' => $oldStatus,
            'new_status' => 'done',
        ]);
        $websites = $request->groupWebsites()->count();
        $request->notes()->create(['note' => $websites > 1
            ? "Done: the change is made on all {$websites} websites."
            : 'Done: the change is made on the website.']);
        AuditService::log(
            action: 'status_changed',
            model: $request,
            description: "Status changed on {$request->reference}: {$oldStatus} → done (made on every website)",
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => 'done'],
        );
        EmailLog::dispatch($request->requester_email, new RequestStatusChanged($request, $oldStatus, 'done'), $request);

        return true;
    }
}
