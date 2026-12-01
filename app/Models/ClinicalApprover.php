<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicalApprover extends Model
{
    protected $fillable = ['name', 'email', 'job_title', 'areas_of_expertise', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('name');
    }

    /**
     * Name and role together, for pickers and for the record of who approved.
     */
    public function label(): string
    {
        return $this->job_title ? "{$this->name} — {$this->job_title}" : $this->name;
    }

    /** Their areas of expertise on one line, or '' when none are recorded. */
    public function expertise(): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $this->areas_of_expertise));
    }

    /**
     * Expertise then name, for choosing who to ask: what they know decides
     * whether they are the right person, so the picker is read by topic. Long
     * lists are cut short here; the full text shows below the picker once
     * chosen.
     */
    public function pickerLabel(): string
    {
        $expertise = $this->expertise();

        return $expertise !== '' ? \Illuminate\Support\Str::limit($expertise, 70)." — {$this->name}" : $this->name;
    }

    /**
     * Ordered by topic for the picker, A–Z by expertise then name. Anyone with
     * no expertise recorded comes last, by name.
     *
     * @param  \Illuminate\Support\Collection<int, self>  $approvers
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function byTopic(\Illuminate\Support\Collection $approvers): \Illuminate\Support\Collection
    {
        return $approvers->sort(fn (self $a, self $b) => [$a->expertise() === '', mb_strtolower($a->expertise()), mb_strtolower($a->name)]
            <=> [$b->expertise() === '', mb_strtolower($b->expertise()), mb_strtolower($b->name)])->values();
    }
}
