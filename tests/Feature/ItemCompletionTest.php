<?php

namespace Tests\Feature;

use App\Mail\RequestStatusChanged;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestItem;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Resolving the last item closes the request and emails the requester — but
 * only when something was actually done. Every item turned down is a decision
 * for a person, not a "your change is complete" email.
 */
class ItemCompletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** @return array{0: ChangeRequest, 1: ChangeRequestItem, 2: ChangeRequestItem} */
    private function twoItems(string $status = 'approved'): array
    {
        $site = Site::create(['name' => 'Community Services', 'domain' => 'items.test', 'is_active' => true]);

        $request = ChangeRequest::create([
            'reference' => 'CR-ITEMS1',
            'request_type' => 'change',
            'site_id' => $site->id,
            'page_url' => '/opening-hours',
            'page_title' => 'Opening hours',
            'cpt_slug' => 'pages',
            'status' => $status,
            'requester_name' => 'Jane Doe',
            'requester_email' => 'jane@example.com',
        ]);

        // sort_order starts at 0, as the wizard saves it.
        $first = ChangeRequestItem::create([
            'change_request_id' => $request->id, 'action_type' => 'change', 'content_area' => 'Main content',
            'description' => 'New hours.', 'sort_order' => 0, 'status' => 'in_progress',
        ]);
        $second = ChangeRequestItem::create([
            'change_request_id' => $request->id, 'action_type' => 'add', 'content_area' => 'Sidebar',
            'description' => 'A phone number.', 'sort_order' => 1, 'status' => 'in_progress',
        ]);

        return [$request, $first, $second];
    }

    private function mark(ChangeRequest $request, ChangeRequestItem $item, string $status)
    {
        return $this->patch(route('admin.requests.items.status', [$request, $item]), ['status' => $status]);
    }

    public function test_resolving_the_last_item_completes_the_request_when_something_was_done(): void
    {
        [$request, $first, $second] = $this->twoItems();
        $this->loginAsAdmin();

        $this->mark($request, $first, 'done');
        $this->assertSame('approved', $request->fresh()->status);

        $this->mark($request, $second, 'not_done')->assertSessionHas('success');

        $this->assertSame('done', $request->fresh()->status);
        Mail::assertSent(RequestStatusChanged::class);
    }

    public function test_every_item_not_done_leaves_the_request_open_and_unannounced(): void
    {
        [$request, $first, $second] = $this->twoItems();
        $this->loginAsAdmin();

        $this->mark($request, $first, 'not_done');
        $this->mark($request, $second, 'not_done')
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'choose Done or Declined'));

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseMissing('change_request_status_log', ['change_request_id' => $request->id, 'new_status' => 'done']);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_the_page_then_asks_for_done_or_declined(): void
    {
        [$request, $first, $second] = $this->twoItems();
        $first->update(['status' => 'not_done']);
        $second->update(['status' => 'not_done']);
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent();

        $this->assertStringContainsString('Every item is marked not done', $html);
        $this->assertStringContainsString('Mark request done', $html);
        $this->assertStringContainsString('Decline request', $html);
    }

    public function test_declining_from_the_prompt_closes_it_with_the_reason(): void
    {
        [$request, $first, $second] = $this->twoItems();
        $first->update(['status' => 'not_done']);
        $second->update(['status' => 'not_done']);
        $this->loginAsAdmin();

        $this->patch(route('admin.requests.status', $request), [
            'status' => 'declined',
            'rejection_reason' => 'Already covered by the services page.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('declined', $request->fresh()->status);
        $this->assertSame('Already covered by the services page.', $request->fresh()->rejection_reason);
    }

    public function test_no_prompt_while_an_item_is_still_open(): void
    {
        [$request, $first] = $this->twoItems();
        $first->update(['status' => 'not_done']);
        $this->loginAsAdmin();

        $this->get(route('admin.requests.show', $request))
            ->assertDontSee('Every item is marked not done');
    }

    public function test_the_last_open_item_says_it_completes_the_request(): void
    {
        [$request, $first, $second] = $this->twoItems();
        $first->update(['status' => 'done']);
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent();

        $this->assertStringContainsString('title="Complete request and email requester"', $html);
        $this->assertStringContainsString('data-confirm="Complete request and email requester?"', $html);
        // Not done on the last item completes it too, because one was done.
        $this->assertStringContainsString('data-confirm="Mark not done, complete request and email requester?"', $html);
    }

    public function test_items_that_are_not_last_carry_no_warning(): void
    {
        [$request] = $this->twoItems();
        $this->loginAsAdmin();

        $html = $this->get(route('admin.requests.show', $request))->assertSuccessful()->getContent();

        $this->assertStringNotContainsString('Complete request and email requester', $html);
    }

    public function test_history_numbers_items_from_one(): void
    {
        [$request, $first, $second] = $this->twoItems();
        $this->loginAsAdmin();

        $this->mark($request, $first, 'done');
        $this->mark($request, $second, 'done');

        $notes = $request->notes()->pluck('note');
        $this->assertContains('Item #1 (Main content) marked as done', $notes);
        $this->assertContains('Item #2 (Sidebar) marked as done', $notes);
        $this->assertFalse($notes->contains(fn ($n) => str_contains($n, 'Item #0')));
    }
}
