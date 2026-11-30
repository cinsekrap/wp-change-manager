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
     *
     * The query is the requester's whole "what is this trying to achieve?"
     * sentence, which never appears verbatim in a short title. So it is cut to
     * its meaningful words, and a suggestion matches when it shares at least
     * two of them, or every meaningful word of its title.
     */
    public function search(Request $request)
    {
        $words = self::significantWords(mb_substr((string) $request->query('q', ''), 0, 500));

        if ($words === []) {
            return response()->json(['results' => []]);
        }

        // Narrow in SQL with a LIKE per word (portable across databases), then
        // score in PHP. The working title is matched but never returned: only
        // the public title is written for publication.
        $candidates = $this->publicQuery()
            ->addSelect('page_title')
            ->where(function ($q) use ($words) {
                foreach (array_slice($words, 0, 12) as $word) {
                    // A word is matched on its root less its last letter, so
                    // "therapy" (from "therapies") still finds "therapies".
                    $root = mb_strlen($word) > 3 ? mb_substr($word, 0, -1) : $word;
                    $q->orWhere('public_title', 'like', '%'.$root.'%')
                        ->orWhere('page_title', 'like', '%'.$root.'%');
                }
            })
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        $results = $candidates
            ->map(function ($cr) use ($words) {
                $titleWords = self::significantWords($cr->public_title.' '.$cr->page_title);
                $shared = count(array_intersect($words, $titleWords));
                $publicWords = self::significantWords((string) $cr->public_title);
                $strong = $publicWords !== [] && array_diff($publicWords, $words) === [];

                return ['cr' => $cr, 'score' => $shared + ($strong ? 10 : 0), 'match' => $shared >= 2 || $strong];
            })
            ->filter(fn ($row) => $row['match'])
            ->sortByDesc('score')
            ->take(5)
            ->values()
            ->map(fn ($row) => [
                'reference' => $row['cr']->reference,
                'title' => $row['cr']->public_title,
                'status' => ChangeRequest::publicStatusLabel($row['cr']->status, 'content'),
                'live' => $row['cr']->status === 'done',
                // Searches on the public list include Live content, so the link
                // finds the item whatever its stage.
                'url' => route('suggestions', ['q' => $row['cr']->public_title]),
                'sites' => $row['cr']->allSites()->pluck('name')->all(),
            ]);

        return response()->json(['results' => $results]);
    }

    /** Words too common to say two suggestions are about the same thing. */
    private const STOP_WORDS = [
        'a', 'about', 'after', 'all', 'also', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'been', 'before',
        'being', 'but', 'by', 'can', 'could', 'did', 'do', 'does', 'doing', 'for', 'from', 'get', 'gets',
        'had', 'has', 'have', 'having', 'he', 'her', 'here', 'him', 'his', 'how', 'if', 'in', 'into', 'is',
        'it', 'its', 'just', 'keep', 'know', 'like', 'make', 'makes', 'many', 'may', 'more', 'most', 'much',
        'must', 'need', 'needs', 'new', 'no', 'not', 'now', 'of', 'off', 'on', 'once', 'one', 'only', 'or',
        'other', 'our', 'out', 'over', 'own', 'people', 'person', 'page', 'pages', 'same', 'she', 'should',
        'so', 'some', 'such', 'than', 'that', 'the', 'their', 'them', 'then', 'there', 'these', 'they',
        'this', 'those', 'through', 'to', 'too', 'under', 'until', 'up', 'us', 'use', 'very', 'want',
        'was', 'way', 'we', 'well', 'were', 'what', 'when', 'where', 'which', 'while', 'who', 'why', 'will',
        'with', 'would', 'you', 'your', 'content', 'information', 'website', 'site', 'help', 'find',
        'better', 'clear', 'clearer', 'easier', 'understand', 'stop', 'tell', 'told', 'ask', 'asking',
    ];

    /**
     * Lower-cased, de-duplicated meaningful words, each cut to a rough root so
     * "referrals" and "referral", "STIs" and "STI", "getting" and "get" count
     * as the same word.
     *
     * @return list<string>
     */
    private static function significantWords(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $word) {
            if (mb_strlen($word) < 3 || in_array($word, self::STOP_WORDS, true)) {
                continue;
            }
            $root = self::root($word);
            // "getting" is as common as "get".
            if (in_array($root, self::STOP_WORDS, true) && $root !== rtrim($word, 's')) {
                continue;
            }
            $out[$root] = true;
        }

        return array_keys($out);
    }

    /**
     * A light trim of common English endings. Not a full stemmer: it only has
     * to send the forms people actually type to the same place, and leave
     * short words and acronyms ("NHS", "STI", "GP") alone.
     */
    private static function root(string $word): string
    {
        $length = mb_strlen($word);

        if ($length > 4 && str_ends_with($word, 'ies')) {
            return mb_substr($word, 0, -3).'y';
        }

        foreach (['ing', 'ed'] as $ending) {
            $stem = mb_substr($word, 0, -strlen($ending));
            if (str_ends_with($word, $ending) && mb_strlen($stem) >= 3 && ! str_ends_with($word, 'eed')) {
                // "getting" -> "gett" -> "get"; "referred" -> "refer".
                if (preg_match('/([^aeioulsz])\1$/u', $stem)) {
                    $stem = mb_substr($stem, 0, -1);
                }

                return self::dropFinalE($stem);
            }
        }

        if (preg_match('/(ss|x|z|ch|sh)es$/u', $word)) {
            return mb_substr($word, 0, -2);
        }

        // A plain plural, but not "-ss" ("access"), "-us" ("virus") or a long
        // "-is" ("diagnosis"). "stis" is short enough to be a plural.
        if ($length >= 4 && str_ends_with($word, 's')
            && ! preg_match('/(ss|us)$/u', $word)
            && ! ($length > 4 && str_ends_with($word, 'is'))) {
            return self::dropFinalE(mb_substr($word, 0, -1));
        }

        return self::dropFinalE($word);
    }

    /** "nurse", "nurses" and "nursing" all become "nurs". */
    private static function dropFinalE(string $word): string
    {
        return mb_strlen($word) > 4 && str_ends_with($word, 'e') ? mb_substr($word, 0, -1) : $word;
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
