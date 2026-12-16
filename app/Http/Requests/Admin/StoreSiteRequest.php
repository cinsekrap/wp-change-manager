<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'domain' => 'required|string|max:255',
            'sitemap_url' => 'nullable|url|max:512',
            'default_approvers' => 'nullable|array',
            'default_approvers.*.name' => 'required|string|max:255',
            'default_approvers.*.email' => 'nullable|email|max:255',
            'default_approvers.*.group' => 'nullable|string|max:255',
            'default_assignee_id' => 'nullable|exists:users,id',
            'requires_approval' => 'boolean',
            'has_content_designer' => 'boolean',
            'has_blog' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated($key, $default);

        if ($key !== null) {
            return $data;
        }

        $data['is_active'] = $this->boolean('is_active');
        $data['default_approvers'] = collect($data['default_approvers'] ?? [])
            ->filter(fn($a) => !empty($a['name']))
            ->map(fn($a) => [
                'name' => $a['name'],
                'email' => $a['email'] ?? null,
                'group' => !empty($a['group']) ? $a['group'] : null,
            ])
            ->values()
            ->all();
        $data['default_assignee_id'] = ($data['default_assignee_id'] ?? null) ?: null;
        $data['requires_approval'] = $this->boolean('requires_approval');
        // Only when the form says: a missing field must not quietly take a
        // site's content designer away.
        if ($this->has('has_content_designer')) {
            $data['has_content_designer'] = $this->boolean('has_content_designer');
        }
        if ($this->has('has_blog')) {
            $data['has_blog'] = $this->boolean('has_blog');
        }

        return $data;
    }
}
