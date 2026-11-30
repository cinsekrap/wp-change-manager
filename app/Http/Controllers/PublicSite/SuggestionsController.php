<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestWatcher;
use App\Models\EmailLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SuggestionsController extends Controller
{
    /**
     * There is no sign-in, so a queue entry is a published page. This is the
     * whole of what may appear on it — set once, here, rather than per view.
     *
     * Never shown: who suggested it, the brief, draft copy,
     * decline reasons, the clinical approver, and the published URLs themselves.
     */
    private const PUBLIC_COLUMNS = [
        'id', 'reference', 'public_title', 'content_type', 'status', 'site_id', 'created_at', 'updated_at',
    ];

    /**
     * A suggestion only becomes public once a content designer has written a
     * public title for it — a requester's own words were not written for
     * publication.
     */
    private function publicQuery()
    {
        return ChangeRequest::query()
            ->select(self::PUBLIC_COLUMNS)
            ->where('request_type', 'content')
            ->whereNotNull('public_title')
            // Declined and cancelled suggestions drop off the list. The suggester is
            // emailed either way, so nobody is left guessing about their own request.
            ->whereNotIn('status', ['declined', 'cancelled'])
            ->with(['site:id,name', 'additionalSites:id,name']);
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));

        // The list is about work in flight, so published content stays out of it
        // until someone searches. Then it belongs in: it is the likeliest thing
        // to be duplicated, and the brief's "already exists?" check links here
        // with the title of what it found.
        $entries = $this->publicQuery()
            ->when($search === '', fn ($q) => $q->where('status', '!=', 'done'))
            ->when($search !== '', fn ($q) => $q->where('public_title', 'like', '%'.$search.'%'))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('public.suggestions', [
            'entries' => $entries,
            'search' => $search,
            'contentTypes' => config('content-types'),
        ]);
    }

    /**
     * Backs the "does something like this already exist?" field on the brief.
     * This is the queue's business case: catching a duplicate at the moment
     * someone is about to ask for one.
     */
    public function search(Request $request)
    {
        $search = trim((string) $request->query('q', ''));

        if (mb_strlen($search) < 3) {
            return response()->json(['results' => []]);
        }

        // Deliberately includes published content: "it already exists" is most often
        // true of something that is finished.
        $results = $this->publicQuery()
            ->where('public_title', 'like', '%'.$search.'%')
            ->limit(5)
            ->get()
            ->map(fn ($cr) => [
                'reference' => $cr->reference,
                'title' => $cr->public_title,
                'status' => ChangeRequest::statusLabel($cr->status, 'content'),
                'sites' => $cr->allSites()->pluck('name')->all(),
            ]);

        return response()->json(['results' => $results]);
    }

    public function watch(Request $request, string $reference)
    {
        $changeRequest = $this->publicQuery()->where('reference', $reference)->firstOrFail();

        // Every card has its own form, so a bad address is reported against the
        // card it was typed into rather than under all of them.
        $validator = Validator::make($request->only('email'), ['email' => 'required|email|max:255']);
        if ($validator->fails()) {
            return $this->backToCard($reference)
                ->withErrors($validator, 'watch')
                ->withInput($request->only('email') + ['watch_reference' => $reference]);
        }
        $validated = $validator->validated();

        $watcher = ChangeRequestWatcher::firstOrNew([
            'change_request_id' => $changeRequest->id,
            'email' => $validated['email'],
        ]);

        // One answer whatever the state. Saying "you are already following that"
        // would let anyone test whether a given address follows a given
        // suggestion, and nobody asking this question needs to know.
        $answer = 'Almost there — check your email and confirm you want these updates.';

        if ($watcher->confirmed_at) {
            return $this->backToCard($reference)->with('success', $answer)->with('watched', $reference);
        }

        // An unconfirmed watcher keeps the token it was already sent. Reissuing
        // it on every request meant anyone submitting somebody else's address
        // could invalidate the confirmation link sitting in their inbox, over
        // and over.
        if (! $watcher->exists || ! $watcher->token) {
            $watcher->token = ChangeRequestWatcher::generateToken();
        }

        $watcher->save();

        EmailLog::dispatch($watcher->email, new \App\Mail\WatchConfirmation($changeRequest, $watcher), $changeRequest);

        return $this->backToCard($reference)->with('success', $answer)->with('watched', $reference);
    }

    /**
     * Back to the card the form was on. The answer, or the error, is shown on
     * that card, and on a long list a plain reload left it off-screen.
     */
    private function backToCard(string $reference)
    {
        $previous = strtok(url()->previous(route('suggestions')), '#');

        return redirect()->to($previous.'#suggestion-'.$reference);
    }

    /**
     * Both of these change something, so neither happens on the click itself.
     *
     * Mail security scanners follow links in messages before anyone reads them.
     * On a GET that acted, a scanner would confirm a subscription the recipient
     * never asked for, and unsubscribe people who never chose to leave.
     */
    public function confirm(string $token)
    {
        return view('public.watch-action', [
            'action' => route('suggestions.confirm.apply', $token),
            'heading' => 'Confirm these updates',
            'body' => 'You asked to be told when this suggestion moves.',
            'button' => 'Yes, send me updates',
        ]);
    }

    public function applyConfirm(string $token)
    {
        $watcher = ChangeRequestWatcher::where('token', $token)->firstOrFail();
        $watcher->update(['confirmed_at' => now()]);

        return redirect()->route('suggestions')->with('success', 'You will now get updates about that suggestion.');
    }

    public function unsubscribe(string $token)
    {
        return view('public.watch-action', [
            'action' => route('suggestions.unsubscribe.apply', $token),
            'heading' => 'Stop these updates',
            'body' => 'You will no longer be told when this suggestion moves.',
            'button' => 'Yes, stop the updates',
        ]);
    }

    public function applyUnsubscribe(string $token)
    {
        $watcher = ChangeRequestWatcher::where('token', $token)->firstOrFail();
        $watcher->delete();

        return redirect()->route('suggestions')->with('success', 'You will not get any more updates about that suggestion.');
    }
}
