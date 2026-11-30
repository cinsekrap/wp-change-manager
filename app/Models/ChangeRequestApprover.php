<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    public const STATUSES = ['pending', 'approved', 'rejected'];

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
     * Pending, emailable, and not yet asked about the current version.
     */
    public function awaitingEmail(): bool
    {
        return $this->canBeEmailed() && $this->requested_at === null;
    }
}
