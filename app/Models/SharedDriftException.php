<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SharedDriftException extends Model
{

    /** The dashboard's group tasks depend on these. */
    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\GroupTasks::forget());
        static::deleted(fn () => \App\Support\GroupTasks::forget());
    }

    protected $fillable = ['shared_page_id', 'section', 'fingerprint', 'marked_by_id'];

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by_id');
    }
}
