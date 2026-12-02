<?php

namespace Submissions\Http\Controllers;

use App\Support\DemoAuth;
use Articles\Support\MockBilling;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Submissions\Models\Submission;
use Submissions\Support\ManuscriptTemplates;
use Submissions\Support\ReviewPanel;
use AdminDashboard\Models\Reviewer;

class SubmissionController extends Controller
{
    /** Tab => statuses shown on the Your Articles page. */
    private const TABS = [
        'all'       => null,
        'review'    => ['submitted', 'under_review'],
        'action'    => ['revisions_requested', 'accepted'],
        'published' => ['published'],
        'rejected'  => ['rejected'],
    ];

    public function index(Request $request)
    {
        $author = $this->currentAuthor();
        if ($author === null) {
            return $this->signInRequired();
        }

        [$role, $name] = $author;

        $all = Submission::where('author_role', $role)
            ->where('author_name', $name)
            ->latest('submitted_at')
            ->get();

        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'all';
        $submissions = self::TABS[$tab] ? $all->whereIn('status', self::TABS[$tab])->values() : $all;

        $counts = collect(self::TABS)->map(fn ($statuses) => $statuses ? $all->whereIn('status', $statuses)->count() : $all->count());
        // "Needs action" = revisions requested, or accepted premium waiting for the publish fee.
        $needsAction = $all->filter(fn ($s) => $s->status === 'revisions_requested' || ($s->status === 'accepted' && $s->access_type === 'paid'))->count();
        $counts['action'] = $needsAction;
        if ($tab === 'action') {
            $submissions = $all->filter(fn ($s) => $s->status === 'revisions_requested' || ($s->status === 'accepted' && $s->access_type === 'paid'))->values();
        }

        $copies = $all->sum(fn ($s) => MockBilling::totalSales($s));
        $hasPublished = $all->where('status', 'published')->where('visibility', 'public')->isNotEmpty();
        $authorUrl = $hasPublished ? route('public.authors.show', ['role' => $role, 'author' => Str::slug($name)]) : null;

        return view('submissions::index', compact('submissions', 'tab', 'counts', 'copies', 'authorUrl'));
    }

    public function create(Request $request)
    {
        if ($this->currentAuthor() === null) {
            return $this->signInRequired();
        }

        return view('submissions::create', [
            'templates'  => ManuscriptTemplates::all(),
            'guidelines' => ManuscriptTemplates::guidelines(),
            // Internal pool only. Authors pick people they know; names are never shown publicly.
            'panelReviewers' => Reviewer::approved()->internal()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $author = $this->currentAuthor();
        if ($author === null) {
            return redirect()->route('submissions.create');
        }

        $data = $request->validate([
            'title'       => 'required|string|max:255',
            'category'    => 'required|in:' . implode(',', array_keys(Submission::CATEGORIES)),
            'abstract'    => 'nullable|string',
            'content'     => 'nullable|string',
            'paper_file'  => 'nullable|file|mimes:pdf,doc,docx|max:10240',
            'visibility'  => 'required|in:public,private',
            'access_type' => 'required|in:free,paid',
            // Suggested reviewers: up to 2 in total, internal and/or outside.
            'suggested_reviewers'   => 'nullable|array|max:' . ReviewPanel::MAX_SUGGESTED,
            'suggested_reviewers.*' => 'integer|exists:reviewers,id',
            'external'              => 'nullable|array|max:' . ReviewPanel::MAX_SUGGESTED,
            'external.*.name'        => 'nullable|string|max:120',
            'external.*.position'    => 'required_with:external.*.name|nullable|string|max:120',
            'external.*.title'       => 'required_with:external.*.name|nullable|string|max:120',
            'external.*.institution' => 'required_with:external.*.name|nullable|string|max:160',
            'external.*.email'       => 'required_with:external.*.name|nullable|email|max:160',
            'external.*.phone'       => 'nullable|string|max:40',
            'external.*.cv'          => 'required_with:external.*.name|nullable|file|mimes:pdf,doc,docx|max:5120',
        ]);

        $internalIds = array_values(array_filter($data['suggested_reviewers'] ?? []));
        $externals = array_values(array_filter($data['external'] ?? [], fn ($x) => ! empty($x['name'])));
        if (count($internalIds) + count($externals) > ReviewPanel::MAX_SUGGESTED) {
            return back()->withInput()->withErrors('You can suggest up to 2 reviewers in total.');
        }
        unset($data['suggested_reviewers'], $data['external']);

        if (empty($data['content']) && ! $request->hasFile('paper_file')) {
            return back()->withInput()->withErrors('Please either write your content or upload a paper file.');
        }

        if (ManuscriptTemplates::hasPlaceholders($data['content'] ?? null)) {
            return back()->withInput()->withErrors('Replace the template guidance in [square brackets] with your own writing.');
        }

        [$role, $name] = $author;

        if ($request->hasFile('paper_file')) {
            $data['file_path'] = $request->file('paper_file')->store('submissions', 'public');
        }

        $data['slug'] = $this->generateUniqueSlug($data['title']);
        // Every premium paper has the same fixed price (stored as a snapshot).
        $data['price'] = $data['access_type'] === 'paid' ? MockBilling::articlePriceRm() : null;

        unset($data['paper_file']);

        $submission = Submission::create([
            ...$data,
            'author_role'  => $role,
            'author_name'  => $name,
            'status'       => 'submitted',
            'submitted_at' => now(),
        ]);

        foreach ($externals as $i => $x) {
            $externals[$i]['cv_path'] = $x['cv']->store('reviewer-cvs', 'local');   // private disk: admin only
            unset($externals[$i]['cv']);
        }
        ReviewPanel::start($submission, $internalIds, $externals);

        return redirect()->route('submissions.index')
            ->with('success', 'Your submission has been received. A panel of 5 anonymous reviewers is being invited.');
    }

    private function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $i = 1;
        while (Submission::where('slug', $slug)->exists()) {
            $slug = "{$base}-" . ++$i;
        }

        return $slug;
    }

    public function show(Request $request, Submission $submission)
    {
        $author = $this->currentAuthor();
        if ($author === null) {
            return $this->signInRequired(403);
        }

        [$role, $name] = $author;

        abort_unless($submission->author_role === $role && $submission->author_name === $name, 403);

        // Anonymous to the author: no reviewer names or titles are passed to the view.
        $reviews = $submission->completedReviews()->orderBy('submitted_at')->get();
        $pendingReviews = $submission->reviews()->whereIn('status', ['invited', 'assigned'])->count();
        $panel = ReviewPanel::progress($submission);
        // The author's own suggestions (they already know these names).
        $suggestions = $submission->reviews()->with('reviewer')->where('source', 'suggested')->get()
            ->map(fn ($r) => [
                'name' => $r->reviewer->name,
                'external' => $r->reviewer->isExternal(),
                'state' => match (true) {
                    $r->status === 'pending_approval' => 'pending',
                    $r->reviewer->status === 'rejected' => 'rejected',
                    default => 'invited',
                },
            ]);
        $copies = MockBilling::totalSales($submission);

        return view('submissions::show', compact('submission', 'reviews', 'pendingReviews', 'panel', 'suggestions', 'copies'));
    }

    /** DEMO: author pays the RM 80 publish fee for an accepted premium paper. */
    public function payFee(Submission $submission)
    {
        $err = MockBilling::payPublishFee($submission);

        return $err
            ? back()->with('mock_error', $err)
            : redirect()->route('submissions.index', ['tab' => 'published'])
                ->with('mock_ok', __('Publish fee paid (demo). “:title” is now live.', ['title' => $submission->title]));
    }

    private function signInRequired(int $status = 200)
    {
        return response()->view('submissions::sign-in', [
            'isStaff' => (bool) session('staff_role'),
        ], $status);
    }

    /** TODO: replace with auth()->user() once unified login exists. */
    private function currentAuthor(): ?array
    {
        return DemoAuth::current();
    }
}
