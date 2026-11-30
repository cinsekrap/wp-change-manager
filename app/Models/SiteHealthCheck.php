<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One run of the site health check against one site: what was looked at,
 * what failed and why, and where that left the site.
 */
class SiteHealthCheck extends Model
{
    public const KIND_FULL = 'full';
    public const KIND_RECHECK = 'recheck';

    public $timestamps = false;

    protected $fillable = ['site_id', 'kind', 'checked_at', 'pages_checked', 'failures', 'warnings', 'duration_ms', 'status'];

    protected function casts(): array
    {
        return [
            'checked_at' => 'datetime',
            'failures' => 'array',
            'warnings' => 'array',
            'pages_checked' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }
}
