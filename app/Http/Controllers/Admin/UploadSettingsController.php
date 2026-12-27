<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Support\UploadRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Which files people may upload, place by place. Super admins only: a change
 * here affects every requester on every site.
 */
class UploadSettingsController extends Controller
{
    public function edit()
    {
        return view('admin.settings.uploads', [
            'rules' => UploadRules::all(),
            'categories' => UploadRules::CATEGORIES,
            'contexts' => UploadRules::CONTEXTS,
            'maxMb' => UploadRules::MAX_MB,
        ]);
    }

    public function update(Request $request)
    {
        $contexts = array_keys(UploadRules::CONTEXTS);

        $request->validate([
            'rules' => 'required|array',
            'rules.*.categories' => 'nullable|array',
            'rules.*.categories.*' => [Rule::in(array_keys(UploadRules::CATEGORIES))],
            'rules.*.max_mb' => 'required|integer|min:1|max:'.UploadRules::MAX_MB,
        ], [
            'rules.*.max_mb.max' => 'The largest file anywhere can be '.UploadRules::MAX_MB.'MB.',
            'rules.*.max_mb.min' => 'Each size limit must be at least 1MB.',
        ]);

        $rules = $request->input('rules', []);

        foreach (UploadRules::ALWAYS_ON as $context) {
            if (empty($rules[$context]['categories'])) {
                return back()->withInput()->withErrors([
                    "rules.{$context}.categories" => UploadRules::CONTEXTS[$context]['label'].' need at least one type of file, or they can\'t be filled in.',
                ]);
            }
        }

        $before = UploadRules::all();
        UploadRules::save(array_intersect_key($rules, array_flip($contexts)));

        AuditService::log(
            action: 'updated',
            description: 'Updated file upload settings',
            oldValues: $before,
            newValues: UploadRules::all(),
        );

        return redirect()->route('admin.settings.uploads')->with('success', 'File upload settings saved.');
    }
}
