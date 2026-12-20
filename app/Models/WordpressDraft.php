<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** New content as a draft post on one website, until an editor publishes it there. */
class WordpressDraft extends Model
{
    protected $fillable = ['change_request_id', 'site_id', 'post_id', 'status', 'by_name', 'url', 'title', 'published_at'];

    protected $casts = ['published_at' => 'datetime'];

    public function request()
    {
        return $this->belongsTo(ChangeRequest::class, 'change_request_id');
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }
}
