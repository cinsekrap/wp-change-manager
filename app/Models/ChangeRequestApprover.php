<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ChangeRequestApprover extends Model
{
    protected $fillable = [
        'change_request_id', 'name', 'email', 'group', 'status', 'notes', 'responded_at', 'recorded_by', 'token',
        'approved_content_hash', 'approved_content_snapshot', 'requested_at',
    ];

    // Mirrors the column default, so a row just created reads as pending
    // before it is reloaded.
    protected $attributes = [
        'status' => 'pending',
    ];

    public static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    protected function casts(): array
    {
        return [
            'responded_at' => 'datetime',
            'requested_at' => 'datetime',
        ];
    }

    // rejected = asked for changes; declined = said no to the whole request
    // (change and access requests only: content is never declined by a clinician).
    public const STATUSES = ['pending', 'approved', 'rejected', 'declined'];

    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class);
    }

    public function recordedByUser()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isGrouped(): bool
    {
        return $this->group !== null;
    }

    /**
     * Can an approval email reach them? A pending approver with no email is
     * followed up by hand; one with no token had their link withdrawn.
     */
    public function canBeEmailed(): bool
    {
        return $this->isPending() && filled($this->email) && filled($this->token);
    }

    /**
     * Out with them now: emailed, with a link that still works, and no answer
     * yet. Chosen but never emailed is not this, and neither is a link that was
     * withdrawn. Everything that says "waiting on" or "with the clinician"
     * uses this, so the page, the list and the dashboard agree.
     */
    public function isOutForDecision(): bool
    {
        return $this->isPending() && $this->requested_at !== null && filled($this->token);
    }

    /** The query form of isOutForDecision(). */
    public function scopeOutForDecision($query)
    {
        return $query->where('change_request_approvers.status', 'pending')
            ->whereNotNull('change_request_approvers.requested_at')
            ->whereNotNull('change_request_approvers.token');
    }

    /**
     * The name to address them by. Clinical approvers are stored as "Name —
     * Job title" so the record shows who signed off in what role; in a
     * sentence or a greeting the role is noise.
     */
    public function displayName(): string
    {
        return Str::before($this->name, ' — ');
    }

    /**
     * Pending, emailable, and not yet asked about the current version.
     */
    public function awaitingEmail(): bool
    {
        return $this->canBeEmailed() && $this->requested_at === null;
    }
}
