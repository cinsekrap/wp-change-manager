<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How one change went on one website: made by the plugin, by hand, or skipped. */
class ChangeRequestItemSite extends Model
{
    /**
     * unconfirmed: WordPress said it was made, but the page's wording doesn't
     * show it, so it isn't counted as made and stays on the WordPress list.
     */
    public const STATUSES = ['applied', 'by_hand', 'skipped', 'unconfirmed'];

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
