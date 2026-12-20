<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One need, as carried by the websites in a group. Each website's copy is a
 * link, by its address on that website.
 */
class SharedPage extends Model
{

    /** The dashboard's group tasks depend on these. */
    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\GroupTasks::forget());
        static::deleted(fn () => \App\Support\GroupTasks::forget());
    }

    protected $fillable = ['site_group_id', 'title'];

    public function group()
    {
        return $this->belongsTo(SiteGroup::class, 'site_group_id');
    }

    public function links()
    {
        return $this->hasMany(SharedPageLink::class);
    }

    /**
     * The shared page a website's page belongs to, if any.
     */
    public static function forPage(int $siteId, string $url): ?self
    {
        $link = SharedPageLink::where('site_id', $siteId)
            ->where('path', SharedPageLink::pathOf($url))
            ->first();

        return $link?->sharedPage;
    }
}
