<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChangeRequestItem extends Model
{
    public const STATUSES = ['in_progress', 'done', 'not_done'];

    protected $fillable = ['change_request_id', 'action_type', 'content_area', 'description', 'current_content', 'sort_order', 'status'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'status' => 'string',
        ];
    }

    /**
     * A drift request is approved because it copies wording that's already
     * live. Once its wording is edited that's no longer true, so it goes back
     * to Requested to be sent for approval like any other change.
     */
    protected static function booted(): void
    {
        static::updated(function (self $item) {
            if (! $item->wasChanged('description')) {
                return;
            }
            $request = $item->changeRequest;
            if (! $request || ! $request->isFromDriftCheck() || ! in_array($request->status, ['approved', 'scheduled'], true)) {
                return;
            }
            $old = $request->status;
            $request->update(['status' => 'requested']);
            ChangeRequestStatusLog::create([
                'change_request_id' => $request->id, 'user_id' => auth()->id(),
                'old_status' => $old, 'new_status' => 'requested',
            ]);
            $request->notes()->create([
                'user_id' => auth()->id(),
                'note' => 'The wording was edited, so it is no longer the wording already live on the other websites. It needs approval like any other change, so it moved back to Requested.',
            ]);
        });
    }

    public function changeRequest()
    {
        return $this->belongsTo(ChangeRequest::class);
    }

    public function files()
    {
        return $this->hasMany(ChangeRequestItemFile::class);
    }

    /** How this change went on each website it's made on. */
    public function siteResults()
    {
        return $this->hasMany(ChangeRequestItemSite::class);
    }
}
