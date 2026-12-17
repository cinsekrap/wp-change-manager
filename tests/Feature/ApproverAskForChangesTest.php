<?php

namespace Tests\Feature;

use App\Mail\ApprovalDeclined;
use App\Mail\ApprovalRequested;
use App\Mail\ClarificationRequested;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApprover;
use App\Models\ChangeRequestItem;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Approvers have three answers on change requests: approve, ask for changes
 * (back to the requester to fix, then to every approver again) and decline
 * (the request ends).
 */
class ApproverAskForChangesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function change(): ChangeRequest
    {
        $site = Site::create(['name' => 'Site', 'domain' => 'site.example', 'is_active' => true]);

        $request = ChangeRequest::create([
            'reference' => 'WCR-'.strtoupper(bin2hex(random_bytes(3))),
            'site_id' => $site->id,
            'page_url' => 'https://site.example/contact',
            'page_title' => 'Contact us',
            'cpt_slug' => 'page',
            'status' => 'referred',
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ]);

        ChangeRequestItem::create([
            'change_request_id' => $request->id,
            'action_type' => 'change',
            'description' => 'Change the phone number to 01234 56789.',
            'sort_order' => 0,
        ]);

        return $request;
    }

    private function approver(ChangeRequest $request, string $name, string $email): ChangeRequestApprover
    {
        return ChangeRequestApprover::create([
            'change_request_id' => $request->id,
            'name' => $name,
            'email' => $email,
            'status' => 'pending',
            'token' => 'tok-'.bin2hex(random_bytes(6)),
            'requested_at' => now(),
        ]);
    }

    public function test_asking_for_changes_sends_it_back_to_the_requester_with_the_notes(): void
    {
        $request = $this->change();
        $ann = $this->approver($request, 'Ann', 'ann@example.com');
        $bob = $this->approver($request, 'Bob', 'bob@example.com');

        $this->post(route('approval.respond', $ann->token), [
            'status' => 'rejected',
            'notes' => 'The number is missing a digit.',
        ])->assertSuccessful()->assertSee('Once they have updated the request');

        $request->refresh();
        $this->assertSame('awaiting_user', $request->status);
        $this->assertSame('referred', $request->previous_status);
        $this->assertStringContainsString('The number is missing a digit.', $request->clarification_message);
        $this->assertStringContainsString('An approver asked for changes', $request->clarification_message);
        $this->assertNull($request->rejection_reason);

        Mail::assertSent(ClarificationRequested::class, fn ($mail) => $mail->hasTo('jane@example.com'));
        Mail::assertNotSent(ApprovalDeclined::class);

        // Bob keeps his link, but can't approve the old version meanwhile.
        $this->assertNotNull($bob->fresh()->token);
        $this->get(route('approval.show', $bob->token))->assertSee('is updating it');
        $this->post(route('approval.respond', $bob->token), ['status' => 'approved'])->assertSee('is updating it');
        $this->assertSame('pending', $bob->fresh()->status);
    }

    public function test_the_approver_can_put_their_name_on_the_notes(): void
    {
        $request = $this->change();
        $ann = $this->approver($request, 'Ann Smith', 'ann@example.com');

        $this->post(route('approval.respond', $ann->token), [
            'status' => 'rejected',
            'notes' => 'Wrong number.',
            'share_details' => '1',
        ]);

        $this->assertStringContainsString('Ann Smith asked for changes', $request->fresh()->clarification_message);
    }

    public function test_once_the_requester_updates_it_every_approver_is_asked_again(): void
    {
        $request = $this->change();
        $ann = $this->approver($request, 'Ann', 'ann@example.com');
        $bob = $this->approver($request, 'Bob', 'bob@example.com');
        $cara = $this->approver($request, 'Cara', 'cara@example.com');

        // Cara approved the first version; Ann then asked for changes.
        $this->post(route('approval.respond', $cara->token), ['status' => 'approved']);
        $this->post(route('approval.respond', $ann->token), ['status' => 'rejected', 'notes' => 'Missing a digit.']);
        Mail::fake();

        $item = $request->items()->first();
        $this->post(URL::signedRoute('respond.store', ['reference' => $request->reference]), [
            'comment' => 'Fixed.',
            'items' => [$item->id => 'Change the phone number to 01234 567890.'],
        ])->assertSuccessful();

        $request->refresh();
        $this->assertSame('referred', $request->status);
        $this->assertSame('Change the phone number to 01234 567890.', $item->fresh()->description);

        foreach ([$ann, $bob, $cara] as $approver) {
            $approver->refresh();
            $this->assertSame('pending', $approver->status, $approver->name);
            $this->assertNotNull($approver->token);
            $this->assertNull($approver->responded_at);
            Mail::assertSent(ApprovalRequested::class, fn ($mail) => $mail->hasTo($approver->email));
        }

        // Cara's earlier approval was for the old version, so it no longer counts.
        $this->assertFalse($request->approvalsAllApproved());

        // Their history keeps the first round.
        $this->assertSame(2, $request->approvalDecisions()->count());
    }

    public function test_an_ordinary_clarification_does_not_re_ask_approvers(): void
    {
        $request = $this->change();
        $ann = $this->approver($request, 'Ann', 'ann@example.com');
        $request->update([
            'status' => 'awaiting_user',
            'clarification_message' => 'Which page?',
            'clarification_requested_at' => now(),
        ]);
        $token = $ann->token;

        $this->post(URL::signedRoute('respond.store', ['reference' => $request->reference]), [
            'comment' => 'The contact page.',
        ])->assertSuccessful();

        $this->assertSame($token, $ann->fresh()->token);
        Mail::assertNotSent(ApprovalRequested::class);
    }

    public function test_declining_ends_the_request_with_the_reason(): void
    {
        $request = $this->change();
        $ann = $this->approver($request, 'Ann', 'ann@example.com');
        $bob = $this->approver($request, 'Bob', 'bob@example.com');

        $this->post(route('approval.respond', $ann->token), [
            'status' => 'declined',
            'notes' => 'We are not changing this number.',
        ])->assertSuccessful()->assertSee('Declined');

        $request->refresh();
        $this->assertSame('declined', $request->status);
        $this->assertSame('We are not changing this number.', $request->rejection_reason);
        $this->assertSame('declined', $ann->fresh()->status);
        $this->assertNull($bob->fresh()->token);
        Mail::assertSent(ApprovalDeclined::class, fn ($mail) => $mail->hasTo('bob@example.com'));
        Mail::assertNotSent(ClarificationRequested::class);
    }

    public function test_content_cannot_be_declined_by_a_clinician(): void
    {
        $request = $this->change();
        $request->updateQuietly(['request_type' => 'content', 'status' => 'awaiting_approval', 'draft_content' => 'Copy.']);
        $helen = $this->approver($request, 'Dr Helen', 'helen@example.com');

        $this->post(route('approval.respond', $helen->token), ['status' => 'declined', 'notes' => 'No.'])
            ->assertStatus(422);

        $this->assertSame('pending', $helen->fresh()->status);
        $this->assertSame('awaiting_approval', $request->fresh()->status);
    }

    public function test_the_team_can_record_either_answer_by_hand(): void
    {
        $request = $this->change();
        $ann = $this->approver($request, 'Ann', 'ann@example.com');
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.approvers.update', [$request, $ann]), [
            'status' => 'rejected',
            'notes' => 'Missing a digit.',
            'responded_at' => now()->format('Y-m-d H:i'),
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'Jane Doe has been asked to update the request'));

        $this->assertSame('awaiting_user', $request->fresh()->status);

        $other = $this->change();
        $bob = $this->approver($other, 'Bob', 'bob@example.com');

        $this->patch(route('admin.requests.approvers.update', [$other, $bob]), [
            'status' => 'declined',
            'notes' => 'No.',
            'responded_at' => now()->format('Y-m-d H:i'),
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'declined'));

        $this->assertSame('declined', $other->fresh()->status);
    }
}
