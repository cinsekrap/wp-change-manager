<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Which files people may upload, and how big, in each place the request form
 * takes uploads. Super admins set these under Configuration › File uploads;
 * until they do, every place takes what it always took (all the file types
 * below, up to 128MB).
 *
 * The upload endpoint checks a file against the rules for the place it was
 * uploaded from, and the submission checks it again against the rules for
 * the place it is attached, so neither the browser nor a stale form can get
 * round them.
 */
class UploadRules
{
    public const SETTING = 'upload_rules';

    /** The most any place can take: what PHP and the host are set up for. */
    public const MAX_MB = 128;

    /** File types, each a set of MIME types the server detects and the extensions the picker offers. */
    public const CATEGORIES = [
        'images' => [
            'label' => 'Images',
            'inline' => 'images',
            'help' => 'JPG, PNG and GIF',
            'mimes' => ['image/jpeg', 'image/png', 'image/gif'],
            'extensions' => ['.jpg', '.jpeg', '.png', '.gif'],
        ],
        'pdf' => [
            'label' => 'PDFs',
            'inline' => 'PDFs',
            'help' => 'PDF',
            'mimes' => ['application/pdf'],
            'extensions' => ['.pdf'],
        ],
        'word' => [
            'label' => 'Word documents',
            'inline' => 'Word documents',
            'help' => 'DOC and DOCX',
            'mimes' => ['application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'extensions' => ['.doc', '.docx'],
        ],
        'spreadsheets' => [
            'label' => 'Spreadsheets',
            'inline' => 'spreadsheets',
            'help' => 'XLS and XLSX',
            'mimes' => ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'extensions' => ['.xls', '.xlsx'],
        ],
        'presentations' => [
            'label' => 'Presentations',
            'inline' => 'presentations',
            'help' => 'PPTX',
            'mimes' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
            'extensions' => ['.pptx'],
        ],
        'video' => [
            'label' => 'Video',
            'inline' => 'video',
            'help' => 'MP4, MOV, WEBM and AVI',
            'mimes' => ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-msvideo'],
            'extensions' => ['.mp4', '.mov', '.webm', '.avi'],
        ],
    ];

    /** The places the request form takes uploads. */
    public const CONTEXTS = [
        'changes' => [
            'label' => 'Attachments on a change',
            'help' => 'The optional files someone attaches to a change on a page. Switching every type off removes the option, so changes have to be described in the form.',
        ],
        'sections' => [
            'label' => 'File sections',
            'help' => 'Sections of a content type that are files, like a page\'s downloads. At least one type must stay on, or those sections can\'t be filled in.',
        ],
        'brief' => [
            'label' => 'Content briefs',
            'help' => 'Supporting files on a suggestion for new content.',
        ],
        'blog' => [
            'label' => 'Blog posts',
            'help' => 'Pictures and documents sent with a blog post.',
        ],
        'issue' => [
            'label' => 'Fault reports and ideas',
            'help' => 'Screenshots and files sent with a fault report or an idea.',
        ],
    ];

    /** Places that must take at least one file type. */
    public const ALWAYS_ON = ['sections'];

    /**
     * The rules for every place, filling in the defaults for anything not
     * saved and ignoring anything unknown (a hand-edited or imported setting).
     *
     * @return array<string, array{categories: list<string>, max_mb: int}>
     */
    public static function all(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING), true);
        $saved = is_array($saved) ? $saved : [];

        $rules = [];
        foreach (array_keys(self::CONTEXTS) as $context) {
            $rules[$context] = self::clean($saved[$context] ?? null);
        }

        return $rules;
    }

    /** @return array{categories: list<string>, max_mb: int} */
    public static function for(string $context): array
    {
        return self::all()[$context] ?? self::clean(null);
    }

    /**
     * Save the rules, as a super admin sends them from the settings page.
     *
     * @param  array<string, array{categories?: array, max_mb?: int|string}>  $rules
     */
    public static function save(array $rules): void
    {
        $clean = [];
        foreach (array_keys(self::CONTEXTS) as $context) {
            $clean[$context] = self::clean($rules[$context] ?? ['categories' => []], false);
        }

        Setting::set(self::SETTING, json_encode($clean));
    }

    public static function allowsUploads(string $context): bool
    {
        return self::for($context)['categories'] !== [];
    }

    /** @return list<string> */
    public static function mimes(string $context): array
    {
        return collect(self::for($context)['categories'])
            ->flatMap(fn ($c) => self::CATEGORIES[$c]['mimes'])
            ->values()
            ->all();
    }

    public static function allowsMime(string $context, ?string $mime): bool
    {
        return $mime !== null && in_array($mime, self::mimes($context), true);
    }

    public static function maxBytes(string $context): int
    {
        return self::for($context)['max_mb'] * 1024 * 1024;
    }

    /** For a file input's accept attribute. */
    public static function accept(string $context): string
    {
        return collect(self::for($context)['categories'])
            ->flatMap(fn ($c) => self::CATEGORIES[$c]['extensions'])
            ->implode(',');
    }

    /** "Images, PDFs and video up to 128MB each", for the help under an uploader. */
    public static function summary(string $context): string
    {
        $rules = self::for($context);
        // How each type reads mid-sentence: "PDFs" and "Word" keep their capitals.
        $labels = collect($rules['categories'])->map(fn ($c, $i) => $i === 0
            ? ucfirst(self::CATEGORIES[$c]['inline'])
            : self::CATEGORIES[$c]['inline']);

        $types = $labels->count() > 1
            ? $labels->slice(0, -1)->implode(', ').' and '.$labels->last()
            : (string) $labels->first();

        return "{$types} up to {$rules['max_mb']}MB each";
    }

    /** What the request form's script needs, for every place. */
    public static function forScript(): array
    {
        return collect(array_keys(self::CONTEXTS))->mapWithKeys(fn ($context) => [$context => [
            'allowed' => self::allowsUploads($context),
            'max_bytes' => self::maxBytes($context),
            'max_mb' => self::for($context)['max_mb'],
            'accept' => self::accept($context),
            'summary' => self::allowsUploads($context) ? self::summary($context) : '',
        ]])->all();
    }

    /**
     * A context's rules, made safe: known types only, a size between 1MB and
     * the maximum. Nothing saved means the defaults (everything, 128MB).
     */
    private static function clean(mixed $rule, bool $defaultsWhenMissing = true): array
    {
        if (! is_array($rule)) {
            return $defaultsWhenMissing
                ? ['categories' => array_keys(self::CATEGORIES), 'max_mb' => self::MAX_MB]
                : ['categories' => [], 'max_mb' => self::MAX_MB];
        }

        $categories = array_values(array_intersect(array_keys(self::CATEGORIES), (array) ($rule['categories'] ?? [])));
        $max = (int) ($rule['max_mb'] ?? self::MAX_MB);

        return [
            'categories' => $categories,
            'max_mb' => max(1, min(self::MAX_MB, $max ?: self::MAX_MB)),
        ];
    }
}
