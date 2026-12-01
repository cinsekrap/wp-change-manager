<?php

namespace App\Console\Commands;

use App\Mail\RequestSlaBreachAwaitingApproval;
use App\Models\ChangeRequest;
use App\Models\EmailLog;
use Illuminate\Console\Command;

class NotifySlaBreachAwaitingApproval extends Command
{
    protected $signature = 'requests:notify-sla-breach';

    protected $description = 'Tell requesters when their request has passed its SLA while waiting for approval';

    /**
     * A request held up by approval looks, from the requester's side, like the
     * team sitting on it. Once it passes its SLA for that reason, say so — once
     * — and suggest they remind whoever needs to approve it.
     */
    public function handle(): int
    {
        $candidates = ChangeRequest::query()
            ->whereIn('request_type', ['change', 'access'])
            ->whereIn('status', ['requires_referral', 'referred'])
            ->whereNull('sla_breach_notified_at')
            ->whereNotNull('requester_email')
            ->where('approval_overridden', false)
            ->whereHas('approvers', fn ($q) => $q->outForDecision())
            ->with(['site', 'cptType'])
            ->get();

        $sent = 0;

        foreach ($candidates as $request) {
            if (! $request->isPastSlaAwaitingApproval()) {
                continue;
            }

            EmailLog::dispatch($request->requester_email, new RequestSlaBreachAwaitingApproval($request), $request);

            $request->forceFill(['sla_breach_notified_at' => now()])->saveQuietly();
            $request->notes()->create([
                'user_id' => null,
                'note' => ChangeRequest::SLA_BREACH_NOTE.'.',
            ]);

            $sent++;
        }

        $this->info("Told {$sent} requester(s) their request is past its SLA while waiting for approval.");

        return self::SUCCESS;
    }
}
