<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Site extends Model
{
    public const HEALTH_OK = 'ok';
    public const HEALTH_PROBLEM = 'problem';
    public const HEALTH_FAILING = 'failing';

    /** A certificate this close to expiry is worth a warning. */
    public const SSL_WARNING_DAYS = 14;

    protected $fillable = ['site_group_id', 'name', 'domain', 'sitemap_url', 'sitemap_refreshed_at', 'default_approvers', 'default_assignee_id', 'requires_approval', 'has_content_designer', 'has_blog', 'is_active', 'plugin_key_hash', 'plugin_seen_at', 'connector_status', 'connector_status_at'];

    /** A hash, but never sent anywhere. */
    protected $hidden = ['plugin_key_hash'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'requires_approval' => 'boolean',
            'has_content_designer' => 'boolean',
            'has_blog' => 'boolean',
            'default_approvers' => 'array',
            'plugin_seen_at' => 'datetime',
            'connector_status' => 'array',
            'connector_status_at' => 'datetime',
            'sitemap_refreshed_at' => 'datetime',
            'health_checked_at' => 'datetime',
            'health_full_checked_at' => 'datetime',
            'health_problem_since' => 'datetime',
            'ssl_expires_at' => 'datetime',
        ];
    }

    public function setDomainAttribute(string $value): void
    {
        // Strip scheme, trailing slashes, paths — store just the hostname
        $value = preg_replace('#^https?://#i', '', $value);
        $this->attributes['domain'] = rtrim(explode('/', $value)[0], '/');
    }

    public function defaultAssignee()
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    public function sitemapPages()
    {
        return $this->hasMany(SitemapPage::class);
    }

    public function changeRequests()
    {
        return $this->hasMany(ChangeRequest::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function healthChecks()
    {
        return $this->hasMany(SiteHealthCheck::class);
    }

    public function latestHealthCheck()
    {
        return $this->hasOne(SiteHealthCheck::class)->latestOfMany('checked_at');
    }

    /** The last daily check, which is the one that samples the sitemap. */
    public function latestFullHealthCheck()
    {
        return $this->hasOne(SiteHealthCheck::class)->ofMany(
            ['checked_at' => 'max'],
            fn ($query) => $query->where('kind', SiteHealthCheck::KIND_FULL),
        );
    }

    /**
     * Sitemap pages that returned 404 on the last daily check. Most likely
     * removed without the sitemap being refreshed, so they are listed rather
     * than counted against the site.
     *
     * @return array<int, array{url: string, title: ?string, message: string}>
     */
    public function missingPages(): array
    {
        return collect($this->latestFullHealthCheck?->warnings ?? [])
            ->where('type', 'missing_page')
            ->values()
            ->all();
    }

    /** Sites with a page that failed on their last check. */
    public function scopeUnhealthy($query)
    {
        return $query->whereIn('health_status', [self::HEALTH_PROBLEM, self::HEALTH_FAILING]);
    }

    public function isUnhealthy(): bool
    {
        return in_array($this->health_status, [self::HEALTH_PROBLEM, self::HEALTH_FAILING], true);
    }

    public function healthLabel(): string
    {
        return match ($this->health_status) {
            self::HEALTH_OK => 'OK',
            self::HEALTH_PROBLEM => 'Problem',
            self::HEALTH_FAILING => 'Failing',
            default => 'Not checked yet',
        };
    }

    /** Chip family for the health badge, from the same set as the status badges. */
    public function healthBadgeClasses(): string
    {
        return match ($this->health_status) {
            self::HEALTH_OK => 'chip-done',
            self::HEALTH_PROBLEM => 'chip-you',
            self::HEALTH_FAILING => 'chip-urgent',
            default => 'chip-closed',
        };
    }

    public function sslExpiresSoon(): bool
    {
        return $this->ssl_expires_at !== null
            && $this->ssl_expires_at->lte(now()->addDays(self::SSL_WARNING_DAYS));
    }

    public function group()
    {
        return $this->belongsTo(SiteGroup::class, 'site_group_id');
    }
}
