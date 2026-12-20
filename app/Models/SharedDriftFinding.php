<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SharedDriftFinding extends Model
{

    /** The dashboard's group tasks depend on these. */
    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\GroupTasks::forget());
        static::deleted(fn () => \App\Support\GroupTasks::forget());
    }

    protected $fillable = ['shared_page_id', 'section', 'fingerprint', 'change_request_id'];

    public function changeRequest(): BelongsTo
    {
        return $this->belongsTo(ChangeRequest::class);
    }

    public function sharedPage(): BelongsTo
    {
        return $this->belongsTo(SharedPage::class);
    }
}
