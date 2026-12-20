<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Websites that carry the same content, with local variations. A need that is
 * on more than one of them must say the same thing on each, apart from its
 * local sections. A website doesn't have to carry every need.
 */
class SiteGroup extends Model
{

    /** The dashboard's group tasks depend on these. */
    protected static function booted(): void
    {
        static::saved(fn () => \App\Support\GroupTasks::forget());
        static::deleted(fn () => \App\Support\GroupTasks::forget());
    }

    /** Each website's own version of these Needs sections (Nic, 2026-12-18). */
    public const DEFAULT_LOCAL_SECTIONS = ['Local useful links', 'Services that can help', 'Areas covered'];

    protected $fillable = ['name', 'shared_cpt_slug', 'local_sections', 'default_approvers', 'default_assignee_id', 'drift_checked_at'];

    /** Needs only, for now (Nic, 2026-12-18). Matches the column's default. */
    protected $attributes = ['shared_cpt_slug' => 'needs'];

    protected function casts(): array
    {
        return [
            'local_sections' => 'array',
            'default_approvers' => 'array',
            'drift_checked_at' => 'datetime',
        ];
    }

    public function sites()
    {
        return $this->hasMany(Site::class)->orderBy('name');
    }

    public function sharedPages()
    {
        return $this->hasMany(SharedPage::class)->orderBy('title');
    }

    public function defaultAssignee()
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    public function sharedType(): ?CptType
    {
        return CptType::where('slug', $this->shared_cpt_slug)->first();
    }

    /** Section names of the shared type, each marked shared or local. */
    public function sections(): array
    {
        $local = $this->localSections();

        return collect($this->sharedType()?->form_config['content_areas'] ?? [])
            ->map(fn ($area) => ['name' => $area['name'], 'local' => in_array($area['name'], $local, true)])
            ->all();
    }

    /** @return list<string> */
    public function localSections(): array
    {
        return $this->local_sections ?? self::DEFAULT_LOCAL_SECTIONS;
    }

    /**
     * Whether a request item's section is this website's own. Each entry of a
     * repeating section arrives numbered ("Local useful links #2"), so the
     * number is ignored.
     */
    public function isLocalSection(?string $section): bool
    {
        return $section !== null && in_array(preg_replace('/ #\d+$/', '', $section), $this->localSections(), true);
    }
}
