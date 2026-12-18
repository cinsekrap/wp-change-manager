<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The content types the websites' theme defines, and the sections people can
 * ask to change on each, taken from its post types and ACF field groups.
 *
 * Slugs are the address each type lives under, because a page's type is read
 * from the first part of its address. Settings, layout switches, filters and
 * video-host details are left out: requesters never change those.
 *
 * Applying it replaces each type's sections with these. A content draft
 * already written into the old ones keeps them as its own version, so it opens
 * exactly as before (see DraftSections).
 */
class ThemeContentTypes
{
    /**
     * @param  list<string>|null  $only  Just these types (by slug), leaving the
     *                                   rest as they are. Their order is kept.
     */
    public static function apply(?array $only = null): void
    {
        $order = 0;

        foreach (self::definitions() as $slug => $type) {
            if ($only !== null && ! in_array($slug, $only, true)) {
                $order++;

                continue;
            }

            $existing = DB::table('cpt_types')->where('slug', $slug)->first();

            if (! $existing) {
                DB::table('cpt_types')->insert([
                    'slug' => $slug,
                    'name' => $type['name'],
                    'description' => $type['description'],
                    'form_config' => json_encode(['content_areas' => $type['areas']]),
                    'sort_order' => $order++,
                    'is_active' => true,
                    'request_mode' => 'normal',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                continue;
            }

            DraftSections::keepFor(
                json_decode($existing->content_kinds ?? 'null', true) ?: [],
                json_decode($existing->form_config ?? 'null', true)['content_areas'] ?? [],
            );

            DB::table('cpt_types')->where('id', $existing->id)->update([
                'form_config' => json_encode(['content_areas' => $type['areas']]),
                'sort_order' => $order++,
                'updated_at' => now(),
            ]);
        }

        self::sortListedPages();
    }

    /**
     * Pages already listed under the new types' addresses move to them now,
     * rather than at each site's next page list refresh.
     */
    private static function sortListedPages(): void
    {
        $slugs = DB::table('cpt_types')->where('is_active', true)->pluck('slug')->all();

        DB::table('sitemap_pages')
            ->where('cpt_slug', 'page')
            ->orderBy('id')
            ->select(['id', 'url'])
            ->chunkById(500, function ($pages) use ($slugs) {
                foreach ($pages as $page) {
                    $path = trim((string) parse_url($page->url, PHP_URL_PATH), '/');
                    $first = strtolower(explode('/', $path)[0] ?? '');
                    if ($first !== '' && $first !== 'page' && in_array($first, $slugs, true)) {
                        DB::table('sitemap_pages')->where('id', $page->id)->update(['cpt_slug' => $first]);
                    }
                }
            });
    }

    public static function definitions(): array
    {
        $summary = self::area('Summary', 'textarea', 'The short description shown in listings and search results.');
        $featureImage = self::area('Feature image', 'file', 'The main picture for this page.');
        $questions = self::group('Questions and answers', [['Question', 'text'], ['Answer', 'textarea']], 'Add each question with its answer.', repeatable: true);
        $writtenBy = self::area('Content written by', 'text');
        $approvedBy = self::area('Content approved by', 'text');
        $feedback = self::group('Feedback', [['Title', 'text'], ['Description', 'textarea'], ['Link', 'text']], 'The box asking people for feedback.');
        $mainContent = self::area('Main content', 'richtext', 'The body of the page.');
        $images = self::area('Images', 'file', 'Say where each one goes on the page.');
        $videoLink = self::area('Video link', 'text', 'A link to the video, for example on YouTube.');
        $sidebarPromo = self::group('Sidebar promo', [['Title', 'text'], ['Text', 'textarea'], ['Button link', 'text']], 'The promo box beside the page content.');
        $links = fn (string $name, string $help) => self::group($name, [['Title', 'text'], ['Description', 'textarea'], ['Link', 'text']], $help, repeatable: true);
        $whoFor = self::area('Who this service is for', 'textarea', 'One per line.');
        $whoNotFor = self::area("Who this service isn't for", 'textarea', 'One per line.');

        return [
            'page' => ['name' => 'Pages', 'description' => 'Standard website pages', 'areas' => [
                self::area('Heading', 'text', 'The large heading at the top of the page.'),
                self::area('Introduction', 'textarea', 'The short paragraph under the heading.'),
                self::group('Button', [['Button text', 'text'], ['Where it goes', 'text']], 'The button at the top of the page.'),
                $mainContent,
                $questions,
                $sidebarPromo,
                self::area('Downloads', 'file', 'Documents people can download from the page.'),
                $images,
                $videoLink,
                $summary,
            ]],
            'services' => ['name' => 'Services', 'description' => 'Service pages', 'areas' => [
                self::area('Introduction', 'textarea', 'The short paragraph at the top of the page.'),
                self::group('About the team', [['Heading', 'text'], ['Content', 'textarea']]),
                self::area('Getting help from the service', 'textarea', 'How people get help: self-referral, a referral form, a professional referral, no referral needed, or through another provider. Include any links or email addresses.'),
                self::area('Referral form', 'file'),
                self::area('Waiting times', 'textarea', 'How long people wait, and anything they should know about it.'),
                $whoFor,
                $whoNotFor,
                $questions,
                self::group('Contact details', [['Telephone', 'text'], ['Email', 'text'], ['App link', 'text'], ['Online help link', 'text']]),
                self::area('Documents', 'file', 'Documents people can download from the page.'),
                $feedback,
                $featureImage,
                $summary,
            ]],
            'professional-services' => ['name' => 'Professional Services', 'description' => 'Service pages for professionals', 'areas' => [
                self::area('Introduction', 'textarea', 'The short paragraph at the top of the page.'),
                self::group('About this service', [['Heading', 'text'], ['Content', 'textarea']]),
                self::area('Referral pathways', 'textarea', 'How professionals refer: online, with a form, by email, no referral needed, or another route. Include any links or email addresses.'),
                self::area('Referral form', 'file'),
                $whoFor,
                $whoNotFor,
                $questions,
                self::group('Contact points', [['Title', 'text'], ['Phone number or email', 'text'], ['Side note', 'text']], 'Add each phone number or email address.', repeatable: true),
                $links('Training, webinars and videos', 'Add each one with a link to it.'),
                self::area('Professional resources', 'file', 'Documents for professionals to download.'),
                $feedback,
                $featureImage,
                self::area('Feature video link', 'text', 'If the page shows a video instead of a picture.'),
                $writtenBy,
                $approvedBy,
                $summary,
            ]],
            'needs' => ['name' => 'Needs', 'description' => 'Pages about a need or condition', 'areas' => [
                self::area('Introduction', 'textarea', 'The short paragraph at the top of the page.'),
                self::group('Summary box', [['Heading', 'text'], ['Content', 'textarea'], ['Disclaimer', 'textarea']]),
                $questions,
                $links('Videos', 'Add each video with a link to it.'),
                self::area('Downloads', 'file', 'Documents people can download from the page.'),
                $links('Useful links', 'Add each link.'),
                $links('Local useful links', 'Links for one area only. Say which area.'),
                $links('Apps', 'Add each app with a link to it.'),
                // The theme links these from the need, one relationship each.
                // Services that can help and Areas covered are this website's
                // own, so differ between websites in a group; the rest match.
                self::area('Self-help guides', 'textarea', 'The self-help guides to link to from this page, one per line.'),
                self::area('Events', 'textarea', 'The events to link to from this page, one per line.'),
                self::area('Related needs', 'textarea', 'The other needs to link to from this page, one per line.'),
                self::area('Services that can help', 'textarea', 'The services on this website that can help, one per line.'),
                self::area('Areas covered', 'textarea', 'The areas this page covers on this website, one per line.'),
                $writtenBy,
                $approvedBy,
                $featureImage,
                $summary,
            ]],
            'self-help-guides' => ['name' => 'Self-Help Guides', 'description' => 'Step-by-step self-help guides', 'areas' => [
                self::area('Introduction', 'textarea', 'The short paragraph at the top of the guide.'),
                self::group('Steps', [['Heading', 'text'], ['Text', 'textarea'], ['Link, service, event or video', 'text']], 'Each step in order.', repeatable: true),
                self::area('Step images and documents', 'file', 'Say which step each one belongs to.'),
                $writtenBy,
                $approvedBy,
                $featureImage,
                $summary,
            ]],
            'case-studies' => ['name' => 'Case Studies', 'description' => 'Case studies', 'areas' => [
                $mainContent,
                $sidebarPromo,
                $images,
                $featureImage,
                $summary,
            ]],
            'latest' => ['name' => 'Latest', 'description' => 'News and articles', 'areas' => [
                $mainContent,
                $images,
                $videoLink,
                self::area('Related events, needs or services', 'textarea', 'The events, needs and services to show with the article.'),
                $featureImage,
                $summary,
            ]],
            'stories' => ['name' => 'Stories', 'description' => 'Stories', 'areas' => [
                self::area('Heading', 'text', 'The large heading at the top of the page.'),
                self::area('Introduction', 'textarea', 'The short paragraph under the heading.'),
                $mainContent,
                $images,
                $summary,
            ]],
            'locations' => ['name' => 'Locations', 'description' => 'Places people visit', 'areas' => [
                self::group('Announcement', [['Title', 'text'], ['Message', 'textarea']], 'A notice shown at the top of the page, such as a closure.'),
                self::area('Announcement start date', 'date'),
                self::area('Announcement end date', 'date'),
                self::area('Opening times', 'textarea'),
                self::area('Address', 'textarea'),
                self::area('Telephone', 'text'),
                self::area('Email', 'text'),
                self::area('Website', 'text'),
                self::area('Parking', 'select', '', ['options' => [
                    'No parking available',
                    'Free on-site parking',
                    'Chargeable on-site parking',
                    'Free on-street parking',
                    'Chargeable on-street parking',
                    'Free parking in a dedicated car park',
                ]]),
                self::area('Other parking', 'text', 'Anything else about parking.'),
                self::area('Services here', 'textarea', 'The services available at this location.'),
                $videoLink,
                $summary,
            ]],
            'events' => ['name' => 'Events', 'description' => 'Events and sessions', 'areas' => [
                self::area('Description', 'richtext', 'What the event is about.'),
                self::area('How often', 'select', '', ['options' => ['One-off', 'Weekly', 'Every two weeks', 'Monthly', 'On set dates']]),
                self::area('Start date', 'date'),
                self::area('End date', 'date'),
                self::area('Times', 'text', 'Start and end time.'),
                self::area('Set dates', 'textarea', 'If it runs on set dates, list them, with a booking link for each if they differ.'),
                self::area('Location', 'text', 'Where it takes place.'),
                self::area('Session type', 'text'),
                self::area('Booking link', 'text'),
                self::area('Online event link', 'text'),
                self::area('Delivered by', 'select', '', ['options' => [
                    'Delivered by us',
                    'Another provider delivers it on our behalf',
                    'Run by another local provider',
                    'Delivered by volunteers',
                ]]),
                self::area('Telephone', 'text'),
                self::area('Email', 'text'),
                self::area('Download', 'file', 'A document people can download.'),
                self::area('Status', 'select', '', ['options' => ['Open', 'Cancelled', 'Rescheduled']]),
                self::area('Status details', 'textarea', 'What has changed, for a cancelled or rescheduled event.'),
                $featureImage,
                $summary,
            ]],
            'people' => ['name' => 'People', 'description' => 'Staff profiles', 'areas' => [
                self::area('Photo', 'file'),
                self::area('Job title', 'text'),
                self::area('Bio', 'richtext'),
                self::area('Email', 'text'),
                self::area('LinkedIn', 'text', 'A link to their LinkedIn profile.'),
            ]],
            'webinars' => ['name' => 'Webinars', 'description' => 'Recorded webinars', 'areas' => [
                self::area('Description', 'richtext'),
                $videoLink,
                self::area('Video caption', 'textarea'),
                self::area('Recorded on', 'date'),
                self::area('Duration', 'text'),
                self::area('Presented by', 'text', 'The service that presented it.'),
                self::area('Transcript', 'richtext'),
                self::area('Downloads', 'file', 'Documents people can download.'),
            ]],
        ];
    }

    /** A section, in the shape the admin form saves. */
    private static function area(string $name, string $type, string $help = '', array $extra = []): array
    {
        return array_merge([
            'name' => $name,
            'type' => $type,
            'required' => false,
            'help' => $help,
            'placeholder' => '',
            'options' => [],
            'word_limit' => null,
            'sub_fields' => [],
            'repeatable' => false,
            'allow_add' => true,
            'reading_age' => in_array($type, ['textarea', 'richtext'], true),
        ], $extra);
    }

    /** @param array<array{0: string, 1: string}> $subFields name and type (text or textarea) */
    private static function group(string $name, array $subFields, string $help = '', bool $repeatable = false): array
    {
        return self::area($name, 'group', $help, [
            'sub_fields' => array_map(fn ($f) => ['name' => $f[0], 'type' => $f[1]], $subFields),
            'repeatable' => $repeatable,
            'reading_age' => in_array('textarea', array_column($subFields, 1), true),
        ]);
    }
}
