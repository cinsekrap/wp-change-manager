<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SitemapPage extends Model
{
    protected $fillable = ['site_id', 'url', 'cpt_slug', 'page_title'];

    protected function casts(): array
    {
        return [
            'health_checked_at' => 'datetime',
        ];
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }
}
