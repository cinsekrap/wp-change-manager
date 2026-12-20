<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\ChangeRequest;
use App\Models\CheckQuestion;
use App\Models\CptType;
use App\Models\Site;
use Illuminate\Support\Facades\Cache;

class WizardController extends Controller
{
    public function index()
    {
        $sites = Site::active()->orderBy('name')->with('group:id,name,shared_cpt_slug')->get(['id', 'name', 'domain', 'has_content_designer', 'has_blog', 'site_group_id']);
        $cptTypes = CptType::active()->ordered()->get(['id', 'slug', 'name', 'description', 'form_config', 'request_mode', 'mode_message']);
        $questions = CheckQuestion::active()->ordered()->get();

        // Jobs a requester picks for new content. A blog post has its own route at step 2.
        $contentTypes = collect(config('content-types'))->reject(fn ($type) => ($type['wizard'] ?? true) === false)->all();
        $contentWaitDays = self::averageContentWaitDays();
        // On a site without a content designer a blog post is a new page of this
        // type, so its form asks for the right parts. Null when no page type is
        // set for blog posts: the requester then picks one, as for any new page.
        $blogCptSlug = CptType::forContentKind('blog_post')?->slug;
        // The page type each kind of new content becomes, so step 4 knows when
        // it's the type a group of websites shares, such as a need.
        $kindTypes = collect($contentTypes)->map(fn ($type, $kind) => CptType::forContentKind($kind)?->slug)->filter()->all();

        return view('public.wizard', compact('sites', 'cptTypes', 'questions', 'contentTypes', 'contentWaitDays', 'blogCptSlug', 'kindTypes'));
    }

    /**
     * Typical days from suggestion to published, over completed content requests.
     *
     * Shown on step 2 so nobody starts a content request expecting a change
     * request's turnaround. A hand-maintained number here would go stale and be
     * worse than none, so it is read from the requests themselves.
     *
     * Cached as a scalar — never an object; the framework cache stores restrict
     * unserialising classes and a cached Carbon has taken the dashboard down before.
     */
    public static function averageContentWaitDays(): ?int
    {
        $cached = Cache::remember('content_wait_days', now()->addHours(6), function () {
            $days = ChangeRequest::query()
                ->where('request_type', 'content')
                ->where('status', 'done')
                ->get(['created_at', 'updated_at'])
                ->map(fn ($cr) => $cr->created_at->diffInDays($cr->updated_at))
                ->filter(fn ($d) => $d >= 0);

            // 0 means "not enough history yet" — a scalar the cache can hold safely.
            return $days->count() < 3 ? 0 : (int) round($days->avg());
        });

        return is_numeric($cached) && $cached > 0 ? (int) $cached : null;
    }
}
