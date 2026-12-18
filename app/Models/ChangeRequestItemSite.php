<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How one change went on one website: made by the plugin, by hand, or skipped. */
class ChangeRequestItemSite extends Model
{
    public const STATUSES = ['applied', 'by_hand', 'skipped'];

    protected $fillable = ['change_request_item_id', 'site_id', 'status', 'note', 'by_name'];

    public function item()
    {
        return $this->belongsTo(ChangeRequestItem::class, 'change_request_item_id');
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }
}
