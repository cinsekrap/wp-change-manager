<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SharedPageLink extends Model
{

    /** The dashboard's group tasks depend on these. */
    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\GroupTasks::forget());
        static::deleted(fn () => \App\Support\GroupTasks::forget());
    }

    protected $fillable = ['shared_page_id', 'site_id', 'path', 'matched_by'];

    public function sharedPage()
    {
        return $this->belongsTo(SharedPage::class);
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    /** The page's address on its website. */
    public function url(): string
    {
        return 'https://'.$this->site->domain.$this->path;
    }

    /**
     * A page address reduced to its path, the same however it was written:
     * "https://site/needs/Back-Pain" and "/needs/back-pain/" are one page.
     */
    public static function pathOf(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';

        return '/'.trim(strtolower($path), '/').(trim($path, '/') === '' ? '' : '/');
    }
}
