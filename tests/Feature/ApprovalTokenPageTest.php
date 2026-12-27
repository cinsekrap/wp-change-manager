<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The page a clinician or site approver reaches from their email. On content, a
 * "no" sends the copy back to the writer, so it must not be presented as a
 * rejection; and an approval only counts against the copy the page showed.
 */
class ApprovalTokenPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function site(string $name = 'HCRG Care Group'): Site
    {
        return Site::create(['name' => $name, 'domain' => strtolower(str_replace(' ', '', $name)).'.example', 'is_active' => true]);
    }

    private function contentAwaitingApproval(string $copy = 'Testing is free and confidential.'): ChangeRequest
    {
        return ChangeRequest::create([
            'reference' => 'CR-'.strtoupper(bin2hex(random_bytes(3))),
            'request_type' => 'content',
            'site_id' => $this->site()->id,
            'page_url' => 'new-content',
            'cpt_slug' => 'content',
            'status' => 'awaiting_approval',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
            'content_type' => 'service_explainer',
            'public_title' => 'Getting tested for STIs',
            'draft_content' => $copy,
        ]);
    }

    private function changeAwaitingApproval(): ChangeRequest
    {
        return ChangeRequest::create([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(3))),
            'site_id' => $this->site()->id,
            'page_url' => 'https://hcrg.example/contact',
            'page_title' => 'Contact us',
            'cpt_slug' => 'page',
            'status' => 'referred',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ]);
    }

    private function approverFor(ChangeRequest $request): ChangeRequestApprover
    {
        return ChangeRequestApprover::create([
            'change_request_id' => $request->id,
            'name' => 'Dr Helen Johal',
            'email' => 'helen@example.com',
            'status' => 'pending',
            'token' => 'tok-'.bin2hex(random_bytes(6)),
        ]);
    }

    public function test_content_offers_ask_for_changes_rather_than_reject(): void
    {
        $request = $this->contentAwaitingApproval();
        $approver = $this->approverFor($request);

        $this->get(route('approval.show', $approver->token))
            ->assertSuccessful()
            ->assertSee('Getting tested for STIs')
            ->assertSee('Ask for changes')
            ->assertSee('Your notes go to the content designer, who will revise the copy and ask you again.')
            ->assertDontSee('Share my name')
            ->assertDontSee('Rejecting this request will decline it')
            ->assertDontSee('Reason for rejection');
    }

    public function test_change_requests_offer_approve_ask_for_changes_and_decline(): void
    {
        $request = $this->changeAwaitingApproval();
        $approver = $this->approverFor($request);

        $this->get(route('approval.show', $approver->token))
            ->assertSuccessful()
            ->assertSee('id="declineBtn"', false)
            ->assertSee('Ask for changes')
            ->assertSee('Declining ends this request.')
            ->assertSee('who can update their request', false)
            ->assertSee('value="declined"', false)
            ->assertSee('Share my name with the requester', false)
            ->assertDontSee('name="content_hash"', false);
    }

    public function test_content_offers_no_decline(): void
    {
        $request = $this->contentAwaitingApproval();
        $approver = $this->approverFor($request);

        $this->get(route('approval.show', $approver->token))
            ->assertSuccessful()
            ->assertSee('Ask for changes')
            ->assertDontSee('id="declineBtn"', false)
            ->assertDontSee('value="declined"', false);
    }

    public function test_the_content_form_carries_a_fingerprint_of_the_copy_it_shows(): void
    {
        $request = $this->contentAwaitingApproval();
        $approver = $this->approverFor($request);

        $this->get(route('approval.show', $approver->token))
            ->assertSee('name="content_hash" value="'.$request->draftContentHash().'"', false);
    }

    public function test_approving_copy_that_changed_while_it_was_read_is_refused(): void
    {
        $request = $this->contentAwaitingApproval('The version the clinician read.');
        $approver = $this->approverFor($request);
        $shownHash = $request->draftContentHash();

        // The designer saves an edit while the clinician is reading.
        $request->update(['draft_content' => 'A newer version with an extra sentence.']);

        $this->post(route('approval.respond', $approver->token), [
            'status' => 'approved',
            'content_hash' => $shownHash,
            'notes' => 'Looks fine.',
        ])
            ->assertStatus(409)
            ->assertSee('This copy changed while you were reading — here is the latest version.', false)
            ->assertSee('A newer version with an extra sentence.')
            ->assertSee('name="content_hash" value="'.$request->fresh()->draftContentHash().'"', false)
            // Their note is kept for the second attempt.
            ->assertSee('Looks fine.');

        $approver->refresh();
        $this->assertSame('pending', $approver->status);
        $this->assertNotNull($approver->token, 'The link must still work for the second read.');
        $this->assertNull($approver->approved_content_hash);
        $this->assertSame('awaiting_approval', $request->fresh()->status);
    }

    public function test_approving_the_copy_that_was_shown_is_recorded_against_it(): void
    {
        $request = $this->contentAwaitingApproval();
        $approver = $this->approverFor($request);

        $this->post(route('approval.respond', $approver->token), [
            'status' => 'approved',
            'content_hash' => $request->draftContentHash(),
        ])->assertSuccessful();

        $approver->refresh();
        $this->assertSame('approved', $approver->status);
        $this->assertSame($request->draftContentHash(), $approver->approved_content_hash);
    }

    public function test_asking_for_changes_is_not_blocked_by_a_newer_draft(): void
    {
        $request = $this->contentAwaitingApproval('Old copy.');
        $approver = $this->approverFor($request);
        $shownHash = $request->draftContentHash();
        $request->update(['draft_content' => 'New copy.']);

        $this->post(route('approval.respond', $approver->token), [
            'status' => 'rejected',
            'content_hash' => $shownHash,
            'notes' => 'The second paragraph is not accurate.',
        ])
            ->assertSuccessful()
            ->assertSee('You asked for changes')
            ->assertSee('the content designer')
            ->assertDontSee('Rejected');

        $this->assertSame('rejected', $approver->fresh()->status);
    }

    public function test_token_pages_have_no_site_navigation(): void
    {
        $request = $this->contentAwaitingApproval();
        $approver = $this->approverFor($request);

        $this->get(route('approval.show', $approver->token))
            ->assertSuccessful()
            ->assertDontSee('Track a request')
            ->assertDontSee('Submit a request')
            ->assertDontSee(route('login'), false);

        // Ordinary public pages keep it.
        $this->get(route('suggestions'))
            ->assertSee('Track a request')
            ->assertSee('Submit a request');
    }

    public function test_content_confirmation_names_its_sites_once(): void
    {
        $request = $this->contentAwaitingApproval();
        $request->update(['status' => 'suggested']);
        $request->additionalSites()->attach($this->site('Virgin Care Services')->id);

        $response = $this->get(URL::temporarySignedRoute('confirmation', now()->addHour(), ['reference' => $request->reference]))
            ->assertSuccessful()
            ->assertSee('HCRG Care Group, Virgin Care Services')
            ->assertSee('Submit another request');

        $this->assertSame(1, substr_count($response->getContent(), 'HCRG Care Group'));
    }
}
