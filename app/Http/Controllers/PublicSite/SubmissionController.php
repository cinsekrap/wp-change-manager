<?php

namespace App\Http\Controllers\PublicSite;

use App\Support\UploadRules;

use App\Http\Controllers\Controller;
use App\Mail\ApprovalRequested;
use App\Mail\NewRequestAlert;
use App\Mail\RequestAssigned;
use App\Mail\RequestSubmitted;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestItem;
use App\Models\ChangeRequestItemFile;
use App\Models\ChangeRequestApprover;
use App\Models\CheckQuestion;
use App\Models\EmailLog;
use App\Models\Setting;
use App\Models\Site;
use App\Models\User;
use App\Support\SharedChange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class SubmissionController extends Controller
{
    public function store(Request $request)
    {
        // A content request carries a brief instead of line items, and the wizard
        // sends an empty items array for it rather than omitting the key. That is
        // a present field, so a blanket min:1 rejected every content submission
        // while leaving the PHP tests — which omit the key — perfectly happy.
        // Bugs and ideas carry their own answers instead, the same way.
        $type = $request->input('request_type');
        $wantsItems = $type !== 'content' && ! in_array($type, ChangeRequest::ISSUE_TYPES, true);
        $isBug = $type === 'bug';
        $isIdea = $type === 'idea';
        // A blog post is content that arrives finished: a title and the post,
        // in place of a brief.
        $isBlog = $type === 'content' && $request->input('content_type') === 'blog_post';
        $briefRule = fn (string $rule) => $isBlog ? 'nullable' : $rule;
        $options = fn (string $key) => \Illuminate\Validation\Rule::in(array_keys(config("issues.{$key}")));

        $validated = $request->validate([
            'site_id' => ['required', \Illuminate\Validation\Rule::exists('sites', 'id')->where('is_active', true)],
            'page_url' => ['required', 'string', 'max:2048', new \App\Rules\WebUrl],
            'page_title' => 'nullable|string|max:512',
            'cpt_slug' => 'required|string|max:100',
            'is_new_page' => 'boolean',
            'request_type' => 'nullable|in:change,access,content,bug,idea',
            'requester_name' => 'required|string|max:255',
            'requester_email' => 'required|email|max:255',
            'requester_phone' => 'nullable|string|max:50',
            'requester_role' => 'nullable|string|max:255',
            'access_recipient_name' => 'required_if:request_type,access|nullable|string|max:255',
            'access_recipient_email' => 'required_if:request_type,access|nullable|email|max:255',
            'check_answers' => 'nullable|array',
            'priority' => 'nullable|in:low,normal,high,urgent',
            'deadline_date' => 'nullable|date|after:today',
            'deadline_reason' => 'nullable|string|max:500',
            // Content requests carry a brief instead of line items.
            'items' => $wantsItems ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'content_type' => ['required_if:request_type,content', 'nullable', \Illuminate\Validation\Rule::in(array_keys(config('content-types')))],
            'content_brief' => 'required_if:request_type,content|nullable|array',
            'content_brief.achieve' => $briefRule('required_with:content_brief|string|max:5000'),
            'content_brief.know_or_do' => $briefRule('required_with:content_brief|string|max:5000'),
            'content_brief.audience' => $briefRule('required_with:content_brief|array|min:1'),
            'content_brief.audience.*' => 'string|max:50',
            'content_brief.measure' => 'nullable|string|max:1000',
            'content_brief.already_exists' => $briefRule('required_with:content_brief|in:yes,no,not_sure'),
            'content_brief.already_exists_detail' => 'nullable|string|max:2000',
            // A blog post's own words, kept where the content designer reads
            // "existing wording to work from".
            'content_brief.existing_wording' => $isBlog ? 'nullable|string|max:100000' : 'nullable',
            'issue' => ($isBug || $isIdea) ? 'required|array' : 'nullable|array',
            'issue.summary' => ($isBug || $isIdea) ? 'required|string|max:200' : 'nullable',
            'issue.what_happened' => $isBug ? 'required|string|max:5000' : 'nullable',
            'issue.expected' => $isBug ? 'required|string|max:5000' : 'nullable',
            'issue.frequency' => $isBug ? ['required', $options('frequency')] : 'nullable',
            'issue.affects' => $isBug ? ['required', $options('affects')] : 'nullable',
            'issue.device' => $isBug ? ['nullable', $options('device')] : 'nullable',
            'issue.browser' => $isBug ? 'nullable|string|max:100' : 'nullable',
            'issue.error_message' => $isBug ? 'nullable|string|max:2000' : 'nullable',
            'issue.problem' => $isIdea ? 'required|string|max:5000' : 'nullable',
            'issue.audience' => $isIdea ? 'required|array|min:1' : 'nullable',
            'issue.audience.*' => $isIdea ? [$options('audience')] : 'nullable',
            'issue.workaround' => $isIdea ? 'nullable|string|max:2000' : 'nullable',
            'issue.driver' => $isIdea ? 'nullable|string|max:2000' : 'nullable',
            'issue.example_url' => $isIdea ? ['nullable', 'string', 'max:2048', new \App\Rules\WebUrl] : 'nullable',
            'brief_files' => 'nullable|array|max:5',
            'brief_files.*.filename' => 'required|string',
            'brief_files.*.original_name' => 'required|string',
            'brief_files.*.title' => 'nullable|string|max:255',
            'brief_files.*.description' => 'nullable|string|max:2000',
            'brief_files.*.mime_type' => 'required|string',
            'brief_files.*.file_size' => 'required|integer',
            'additional_site_ids' => 'nullable|array',
            'additional_site_ids.*' => [\Illuminate\Validation\Rule::exists('sites', 'id')->where('is_active', true)],
            'items.*.action_type' => 'required|in:add,change,delete,access_request',
            'items.*.content_area' => 'nullable|string|max:255',
            'items.*.description' => 'required|string|max:5000',
            // A change must capture the current content so the difference is clear.
            // Required on a change, unless the change brings new files (checked below):
            // a replacement document has no wording to compare.
            'items.*.current_content' => 'nullable|string|max:5000',
            'items.*.files' => 'nullable|array|max:5',
            'items.*.files.*.filename' => 'required|string',
            'items.*.files.*.original_name' => 'required|string',
            'items.*.files.*.title' => 'nullable|string|max:255',
            'items.*.files.*.description' => 'nullable|string|max:2000',
            'items.*.files.*.mime_type' => 'required|string',
            'items.*.files.*.file_size' => 'required|integer',
        ]);

        // A change must actually differ from the current content (no-op guard).
        // Compare normalised text so a curly-quote/nbsp-only "difference" — which
        // renders as an empty diff — is still rejected.
        $validator = \Illuminate\Support\Facades\Validator::make([], []);
        foreach (($validated['items'] ?? []) as $i => $item) {
            if (($item['action_type'] ?? null) === 'change' && blank($item['current_content'] ?? null) && empty($item['files'])) {
                $validator->errors()->add("items.{$i}.current_content", 'Please provide the current content for each change so we can see what is different.');
            }
            if (($item['action_type'] ?? null) === 'change' && isset($item['current_content']) && empty($item['files'])) {
                $current = trim(\App\Support\WordDiff::normalize((string) $item['current_content']));
                $updated = trim(\App\Support\WordDiff::normalize((string) $item['description']));
                if ($current === $updated) {
                    $validator->errors()->add("items.{$i}.description", 'The updated content is identical to the current content — please mark up what should change.');
                }
            }
        }
        // A new page sent as a change request carries its own copy, so it is for
        // sites without a content designer; elsewhere new content starts as a brief.
        if (($validated['request_type'] ?? 'change') === 'change' && ! empty($validated['is_new_page'])) {
            if (blank($validated['page_title'] ?? null)) {
                $validator->errors()->add('page_title', 'Give the new page a title.');
            }
            if (Site::find($validated['site_id'])?->has_content_designer) {
                $validator->errors()->add('site_id', 'New content for this website goes to its content designer. Go back and choose "Something new" to write a brief.');
            }
        }
        // A blog post needs a title and the post, typed in or as a document,
        // and goes only to a site with a blog and a content designer to pick it
        // up. Without a designer the wizard sends it as a new page instead.
        if ($isBlog) {
            if (blank($validated['page_title'] ?? null)) {
                $validator->errors()->add('page_title', 'Give the post a title.');
            }
            if (blank($validated['content_brief']['existing_wording'] ?? null) && empty($validated['brief_files'])) {
                $validator->errors()->add('content_brief.existing_wording', 'Add the post: type it in, or attach it as a document.');
            }
            $site = Site::find($validated['site_id']);
            if (! $site?->has_blog || ! $site->has_content_designer) {
                $validator->errors()->add('site_id', "Blog posts for this website can't be sent this way. Go back and choose another option.");
            }
            // Only the post: none of the brief's questions were asked.
            $validated['content_brief'] = ['existing_wording' => $validated['content_brief']['existing_wording'] ?? null];
        }

        // Access requests must target a self-service content type
        if (($validated['request_type'] ?? 'change') === 'access') {
            $cptType = \App\Models\CptType::where('slug', $validated['cpt_slug'])->first();
            if (!$cptType || !$cptType->isSelfService()) {
                $validator->errors()->add('cpt_slug', 'Access requests are not available for this content type.');
            }
        }

        $lane = $validated['request_type'] ?? 'change';

        // A change is to a page in the site's list, and nothing else. Pasted
        // addresses used to be allowed for pages the list missed; people used
        // them to send the wrong page, or a document of changes in place of the
        // request itself. A page that isn't listed can't be changed this way.
        if ($lane === 'change' && empty($validated['is_new_page'])) {
            $listed = \App\Models\SitemapPage::where('site_id', $validated['site_id'])
                ->where('url', $validated['page_url'])
                ->first();
            if (! $listed) {
                $validator->errors()->add('page_url', 'Choose the page from the list for this website.');
            } else {
                $validated['page_title'] = $listed->page_title;
                $validated['cpt_slug'] = $listed->cpt_slug ?: $validated['cpt_slug'];
            }
        }

        // A bug or idea is about one page of the chosen site, or the whole site.
        if (in_array($lane, ChangeRequest::ISSUE_TYPES, true) && $validated['page_url'] !== ChangeRequest::WHOLE_SITE) {
            $site = Site::find($validated['site_id']);
            if (! $site || ! self::isOnSite($validated['page_url'], $site->domain)) {
                $validator->errors()->add('page_url', 'The page address must be a page on '.($site->domain ?? 'the chosen website').'.');
            }
            $validated['page_title'] = null;
        }

        if ($lane !== 'access') {
            $answers = $this->answersForLane($validated['check_answers'] ?? [], $lane, $validator);
            if (array_key_exists('check_answers', $validated)) {
                $validated['check_answers'] = $answers;
            }
        }

        // A new page goes on other websites only as a need shared across its
        // website's group, and then only on the group's other websites.
        if ($lane === 'change' && ! empty($validated['is_new_page'])) {
            $home = Site::with('group')->find($validated['site_id']);
            $validated['additional_site_ids'] = $home?->group && $home->group->shared_cpt_slug === ($validated['cpt_slug'] ?? null)
                ? array_values(array_intersect(
                    array_map('intval', $validated['additional_site_ids'] ?? []),
                    Site::where('site_group_id', $home->site_group_id)->where('is_active', true)->pluck('id')->all(),
                ))
                : [];
        }

        // The main home is never also one of its own additional sites.
        if (! empty($validated['additional_site_ids'])) {
            $validated['additional_site_ids'] = array_values(array_diff(
                array_map('intval', $validated['additional_site_ids']),
                [(int) $validated['site_id']]
            ));
        }

        $this->checkFilesAgainstUploadRules($request, $validated, $lane, $isBlog, $validator);

        if ($validator->errors()->isNotEmpty()) {
            throw new \Illuminate\Validation\ValidationException($validator);
        }

        $createdApprovers = [];

        $changeRequest = DB::transaction(function () use ($validated, &$createdApprovers) {
            $reference = ChangeRequest::generateReference();

            $changeRequest = ChangeRequest::create([
                'reference' => $reference,
                'request_type' => $validated['request_type'] ?? 'change',
                'site_id' => $validated['site_id'],
                'page_url' => $validated['page_url'],
                'page_title' => $validated['page_title'] ?? null,
                'cpt_slug' => $validated['cpt_slug'],
                'is_new_page' => $validated['is_new_page'] ?? false,
                'content_type' => $validated['content_type'] ?? null,
                'content_brief' => $validated['content_brief'] ?? null,
                'issue_details' => in_array($validated['request_type'] ?? 'change', ChangeRequest::ISSUE_TYPES, true)
                    ? self::issueDetails($validated['request_type'], $validated['issue'] ?? [])
                    : null,
                // Content starts as a suggestion: nothing is committed until it is
                // agreed.
                'status' => ($validated['request_type'] ?? 'change') === 'content' ? 'suggested' : 'requested',
                'priority' => $validated['priority'] ?? 'normal',
                'requester_name' => $validated['requester_name'],
                'requester_email' => $validated['requester_email'],
                'requester_phone' => $validated['requester_phone'] ?? null,
                'requester_role' => $validated['requester_role'] ?? null,
                'access_recipient_name' => $validated['access_recipient_name'] ?? null,
                'access_recipient_email' => $validated['access_recipient_email'] ?? null,
                'check_answers' => $validated['check_answers'] ?? null,
                'deadline_date' => $validated['deadline_date'] ?? null,
                'deadline_reason' => $validated['deadline_reason'] ?? null,
            ]);

            // Additional sites this content should also appear on. site_id stays the
            // main home, so these rows are purely additive.
            // A new page holds the place of the page it will become on each.
            if (!empty($validated['additional_site_ids'])) {
                $changeRequest->additionalSites()->sync(! empty($validated['is_new_page']) && ($validated['request_type'] ?? 'change') === 'change'
                    ? collect($validated['additional_site_ids'])->mapWithKeys(fn ($id) => [$id => ['page_url' => 'new-page']])->all()
                    : $validated['additional_site_ids']);
            }

            foreach (($validated['brief_files'] ?? []) as $fileData) {
                if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.\w+$/', $fileData['filename'])) {
                    continue;
                }

                $tempPath = "uploads/temp/{$fileData['filename']}";

                if (!Storage::disk('local')->exists($tempPath)) {
                    continue;
                }

                $fullPath = Storage::disk('local')->path($tempPath);
                $actualSize = filesize($fullPath);
                $actualMime = mime_content_type($fullPath) ?: 'application/octet-stream';

                $permanentPath = "uploads/{$changeRequest->reference}/{$fileData['filename']}";
                Storage::disk('local')->move($tempPath, $permanentPath);

                ChangeRequestItemFile::create([
                    'change_request_id' => $changeRequest->id,
                    'original_filename' => $fileData['original_name'],
                    'title' => $fileData['title'] ?? null,
                    'description' => $fileData['description'] ?? null,
                    'stored_path' => $permanentPath,
                    'mime_type' => $actualMime,
                    'file_size' => $actualSize,
                ]);
            }

            foreach (($validated['items'] ?? []) as $index => $itemData) {
                $item = ChangeRequestItem::create([
                    'change_request_id' => $changeRequest->id,
                    'action_type' => $itemData['action_type'],
                    'content_area' => $itemData['content_area'] ?? null,
                    'description' => $itemData['description'],
                    'current_content' => $itemData['current_content'] ?? null,
                    'sort_order' => $index,
                ]);

                // Move files from temp to permanent storage
                if (!empty($itemData['files'])) {
                    foreach ($itemData['files'] as $fileData) {
                        // Validate filename format
                        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.\w+$/', $fileData['filename'])) {
                            continue;
                        }

                        $tempPath = "uploads/temp/{$fileData['filename']}";

                        if (!Storage::disk('local')->exists($tempPath)) {
                            continue;
                        }

                        // Read actual metadata from file on disk, don't trust client
                        $fullPath = Storage::disk('local')->path($tempPath);
                        $actualSize = filesize($fullPath);
                        $actualMime = mime_content_type($fullPath) ?: 'application/octet-stream';

                        $permanentPath = "uploads/{$changeRequest->reference}/{$fileData['filename']}";
                        Storage::disk('local')->move($tempPath, $permanentPath);

                        ChangeRequestItemFile::create([
                            'change_request_item_id' => $item->id,
                            'original_filename' => $fileData['original_name'],
                            'title' => $fileData['title'] ?? null,
                            'description' => $fileData['description'] ?? null,
                            'stored_path' => $permanentPath,
                            'mime_type' => $actualMime,
                            'file_size' => $actualSize,
                        ]);
                    }
                }
            }

            // A change to a shared need's shared sections is made on every
            // website in its group that has the need, approved once.
            $isChange = !$changeRequest->isContentRequest() && !$changeRequest->isIssue() && !$changeRequest->isAccessRequest()
                && !($validated['is_new_page'] ?? false);
            $acrossGroup = $isChange
                ? SharedChange::find(
                    (int) $validated['site_id'],
                    $validated['page_url'] ?? null,
                    collect($validated['items'] ?? [])->pluck('content_area')->all(),
                )
                : null;
            if ($acrossGroup) {
                $changeRequest->additionalSites()->sync($acrossGroup['others']->mapWithKeys(fn ($link) => [
                    $link->site_id => ['page_url' => $link->url()],
                ])->all());
            }

            // Check if auto-referral should proceed
            $site = Site::find($validated['site_id']);
            $checkAnswers = $changeRequest->check_answers ?? [];
            $allChecksPassed = collect($checkAnswers)->every(fn($a) => !empty($a['pass']));
            // A content suggestion must never auto-refer. There is nothing to approve
            // yet — it has not been scoped or written — and referring it would
            // email approvers about copy that does not exist while telling the
            // requester it will take months. Content leaves 'suggested' by hand.
            // Bugs and ideas are never approved: releases are approved as a whole.
            $canAutoRefer = $allChecksPassed
                && !$site->requires_approval
                && !$changeRequest->isContentRequest()
                && !$changeRequest->isIssue();

            // Only auto-add approvers and send emails if checks pass and site doesn't require manual approval
            // A new need across the group is approved by the group's route too.
            $newGroupPage = ($validated['is_new_page'] ?? false) && !$changeRequest->isContentRequest()
                && !empty($validated['additional_site_ids']) ? $site->group : null;
            $routeGroup = $acrossGroup['group'] ?? $newGroupPage;
            $defaultApprovers = $routeGroup && !empty($routeGroup->default_approvers)
                ? $routeGroup->default_approvers
                : ($site->default_approvers ?? []);

            if ($canAutoRefer && !empty($defaultApprovers)) {
                foreach ($defaultApprovers as $approver) {
                    $createdApprovers[] = $changeRequest->approvers()->create([
                        'name' => $approver['name'],
                        'email' => $approver['email'] ?? null,
                        'group' => $approver['group'] ?? null,
                        'token' => ChangeRequestApprover::generateToken(),
                    ]);
                }

                $hasEmailApprovers = collect($defaultApprovers)->contains(fn($a) => !empty($a['email']));
                $changeRequest->update(['status' => $hasEmailApprovers ? 'referred' : 'requires_referral']);
            }
            // If checks failed, stays at 'requested' — admin decides whether to send for approval

            return $changeRequest;
        });

        // Send email notifications
        // A content suggestion is not a submitted change request: it sets a very
        // different expectation about what happens next and how long it takes.
        EmailLog::dispatch(
            $changeRequest->requester_email,
            match (true) {
                $changeRequest->isContentRequest() => new \App\Mail\ContentSuggestionReceived($changeRequest),
                $changeRequest->isIssue() => new \App\Mail\IssueReceived($changeRequest),
                default => new RequestSubmitted($changeRequest),
            },
            $changeRequest
        );

        // Send approval request emails (only if approvers were auto-added)
        foreach ($createdApprovers as $approver) {
            if ($approver->email && $approver->token) {
                EmailLog::dispatch($approver->email, new ApprovalRequested($changeRequest, $approver), $changeRequest);
                $approver->update(['requested_at' => now()]);
            }
        }

        // Auto-assign to the site's default assignee (if configured), or the
        // group's for a change made across a group.
        $changeRequest->load(['site', 'additionalSites']);
        $assigneeId = SharedChange::defaultAssigneeId($changeRequest);
        if ($assigneeId) {
            $assignee = User::find($assigneeId);
            if ($assignee && $assignee->is_active) {
                $changeRequest->update(['assigned_to' => $assignee->id]);
                EmailLog::dispatch($assignee->email, new RequestAssigned($changeRequest, $assignee), $changeRequest);
            }
        }

        // Notify admins about the new request (if configured)
        $alertEmail = Setting::get('new_request_alert_email');
        if ($alertEmail) {
            EmailLog::dispatch($alertEmail, new NewRequestAlert($changeRequest), $changeRequest);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'reference' => $changeRequest->reference,
                'redirect' => URL::temporarySignedRoute('confirmation', now()->addDays(90), ['reference' => $changeRequest->reference]),
            ]);
        }

        return redirect(URL::temporarySignedRoute('confirmation', now()->addDays(90), ['reference' => $changeRequest->reference]));
    }

    /**
     * Keeps only the answers to questions asked on this kind of request, and
     * works out whether each one passes from the question itself: the pass flag
     * decides auto-referral, so it isn't taken from the browser. Answers that
     * name no question come from older clients and are kept as sent.
     */
    private function answersForLane(array $given, string $lane, \Illuminate\Validation\Validator $validator): array
    {
        $questions = CheckQuestion::active()->forLane($lane)->get()->keyBy('id');

        $answers = [];
        foreach ($given as $answer) {
            if (! is_array($answer)) {
                continue;
            }
            if (! isset($answer['question_id'])) {
                $answers[] = $answer;
                continue;
            }
            $question = is_numeric($answer['question_id']) ? $questions->get((int) $answer['question_id']) : null;
            if (! $question) {
                continue;
            }
            $answer['question_id'] = $question->id;
            $reply = $answer['answer'] ?? null;
            $answer['pass'] = is_string($reply) && $question->answerPasses($reply);
            $answers[] = $answer;
        }

        $answered = collect($answers)->pluck('question_id')->filter()->map(fn ($id) => (int) $id)->all();
        foreach ($questions->where('is_required', true) as $question) {
            if (! in_array($question->id, $answered, true)) {
                $validator->errors()->add('check_answers', 'Please answer: '.$question->question_text);
            }
        }

        return $answers;
    }

    /**
     * Only the answers that belong to this kind of report, trimmed, with empty
     * ones dropped.
     */
    /**
     * Every attached file must suit the place it is attached, under today's
     * rules: a file uploaded for a file section can't be passed off as an
     * attachment on a change, and a type switched off since it was uploaded
     * is refused. The file on disk decides its type, not what the browser said.
     */
    private function checkFilesAgainstUploadRules(Request $request, array $validated, string $lane, bool $isBlog, $validator): void
    {
        $uploadedFor = $request->session()->get('upload_contexts', []);

        $check = function (array $file, string $context, string $errorKey) use ($uploadedFor, $validator) {
            $name = $file['filename'] ?? '';
            $original = $file['original_name'] ?? 'A file';

            // Every upload since this check began records where it was for;
            // one from before has no record, and is still checked below.
            $recorded = $uploadedFor[$name] ?? null;
            if ($recorded !== null && $recorded !== $context) {
                $validator->errors()->add($errorKey, "{$original} was uploaded somewhere else in the form. Remove it and upload it again here.");

                return;
            }

            $path = "uploads/temp/{$name}";
            if (! preg_match('/^[0-9a-f-]{36}\.\w+$/', $name) || ! Storage::disk('local')->exists($path)) {
                return; // Skipped when the files are moved, as before.
            }

            $fullPath = Storage::disk('local')->path($path);
            if (! UploadRules::allowsMime($context, mime_content_type($fullPath) ?: null)) {
                $validator->errors()->add($errorKey, "{$original} isn't a type of file accepted here any more. Remove it to send your request.");
            } elseif (filesize($fullPath) > UploadRules::maxBytes($context)) {
                $validator->errors()->add($errorKey, "{$original} is larger than ".UploadRules::for($context)['max_mb'].'MB. Remove it to send your request.');
            }
        };

        $briefContext = in_array($lane, ChangeRequest::ISSUE_TYPES, true) ? 'issue' : ($isBlog ? 'blog' : 'brief');
        foreach (($validated['brief_files'] ?? []) as $i => $file) {
            $check($file, $briefContext, "brief_files.{$i}");
        }

        // A change's files are its attachments, unless the change is to a
        // section that is itself files.
        $fileSections = collect(\App\Models\CptType::where('slug', $validated['cpt_slug'])->first()?->form_config['content_areas'] ?? [])
            ->where('type', 'file')
            ->pluck('name')
            ->all();

        foreach (($validated['items'] ?? []) as $i => $item) {
            $context = in_array($item['content_area'] ?? null, $fileSections, true) ? 'sections' : 'changes';
            foreach (($item['files'] ?? []) as $j => $file) {
                $check($file, $context, "items.{$i}.files.{$j}");
            }
        }
    }

    private static function issueDetails(string $type, array $given): array
    {
        $keys = $type === 'bug'
            ? ['summary', 'what_happened', 'expected', 'frequency', 'affects', 'device', 'browser', 'error_message']
            : ['summary', 'problem', 'audience', 'workaround', 'driver', 'example_url'];

        $details = [];
        foreach ($keys as $key) {
            $value = $given[$key] ?? null;
            $value = is_array($value) ? array_values(array_unique($value)) : (is_string($value) ? trim($value) : null);
            if ($value !== null && $value !== '' && $value !== []) {
                $details[$key] = $value;
            }
        }

        return $details;
    }

    /**
     * Is this an http(s) address on the site's domain, or a subdomain of it?
     * A site recorded as www.example.org also accepts example.org.
     */
    public static function isOnSite(string $url, string $domain): bool
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        $base = strtolower(preg_replace('/:\d+$/', '', trim($domain)));
        $base = preg_replace('/^www\./', '', $base);
        if ($base === '') {
            return false;
        }

        return $host === $base || str_ends_with($host, '.'.$base);
    }

    public function confirmation(string $reference)
    {
        $changeRequest = ChangeRequest::where('reference', $reference)
            ->with(['site', 'items'])
            ->firstOrFail();

        return view('public.confirmation', compact('changeRequest'));
    }
}
