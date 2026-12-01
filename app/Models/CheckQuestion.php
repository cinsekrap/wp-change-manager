<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheckQuestion extends Model
{
    protected $fillable = ['question_text', 'options', 'sort_order', 'is_active', 'is_required', 'applies_to'];

    /** Which requests a question is asked on, as shown to admins. */
    public const APPLIES_TO = [
        'change' => 'Change requests',
        'content' => 'New content',
        'both' => 'Change requests and new content',
        'issue' => 'Bugs and ideas',
    ];

    protected $attributes = [
        'applies_to' => 'change',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_active' => 'boolean',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Questions asked on a given kind of request. Bugs and ideas have their
     * own category: "Both" means change requests and new content only.
     */
    public function scopeForLane($query, string $lane)
    {
        return $query->whereIn('applies_to', self::categoriesFor($lane));
    }

    public function appliesToLane(string $lane): bool
    {
        return in_array($this->applies_to, self::categoriesFor($lane), true);
    }

    /** @return list<string> */
    private static function categoriesFor(string $lane): array
    {
        return in_array($lane, ChangeRequest::ISSUE_TYPES, true) || $lane === 'issue'
            ? ['issue']
            : [$lane, 'both'];
    }

    public function appliesToLabel(): string
    {
        return self::APPLIES_TO[$this->applies_to] ?? self::APPLIES_TO['change'];
    }

    /**
     * Whether an answer lets a request through, read from the question itself
     * rather than trusted from the browser. An answer that matches no option
     * (the options changed after the form was loaded) counts as not passing.
     */
    public function answerPasses(string $answer): bool
    {
        foreach ($this->options ?? [] as $option) {
            $label = is_array($option) ? ($option['label'] ?? '') : $option;
            if ($label === $answer) {
                return is_array($option) && ! empty($option['pass']);
            }
        }

        return false;
    }
}
