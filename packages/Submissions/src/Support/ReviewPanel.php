<?php

namespace Submissions\Support;

use AdminDashboard\Models\Reviewer;
use App\Models\MockEmail;
use Illuminate\Support\Str;
use Submissions\Models\Submission;
use Submissions\Models\SubmissionReview;

/**
 * Builds and maintains the anonymous review panel for a paper.
 *
 * - SIZE reviewers per paper. The author may suggest up to MAX_SUGGESTED of them:
 *   internal reviewers they know, or an outside reviewer (CV + contact details)
 *   who must be approved by an admin first.
 * - Remaining seats are drawn at random from the internal pool.
 * - Every panel member gets an email invitation and accepts or declines.
 *   A decline (or a rejected outside candidate) frees the seat for another random draw.
 * - The editor can decide only once SIZE reviews are completed.
 */
class ReviewPanel
{
    public const SIZE = 5;
    public const MAX_SUGGESTED = 2;
    public const DUE_DAYS = 14;

    /** Statuses that hold a seat on the panel. */
    public const ACTIVE = ['pending_approval', 'invited', 'assigned', 'completed'];

    /**
     * Record the author's suggestions, then fill the panel at random.
     *
     * @param int[] $internalIds approved internal reviewer ids
     * @param array[] $externals [name, position, title, institution, email, phone, cv_path]
     */
    public static function start(Submission $s, array $internalIds = [], array $externals = []): void
    {
        $seats = self::MAX_SUGGESTED;

        foreach (array_unique(array_map('intval', $internalIds)) as $id) {
            if ($seats-- <= 0) {
                break;
            }
            if ($reviewer = Reviewer::approved()->internal()->find($id)) {
                self::invite(self::seat($s, $reviewer, 'suggested'));
            }
        }

        foreach ($externals as $x) {
            if ($seats-- <= 0) {
                break;
            }
            $reviewer = Reviewer::firstOrNew(['email' => strtolower($x['email'])]);
            if (! $reviewer->exists) {
                $reviewer->fill([
                    'name' => $x['name'], 'slug' => Str::slug($x['name']) . '-' . Str::lower(Str::random(4)),
                    'title' => $x['title'], 'position' => $x['position'], 'institution' => $x['institution'],
                    'phone' => $x['phone'] ?? null, 'cv_path' => $x['cv_path'] ?? null, 'field' => $s->category,
                    'origin' => 'external', 'status' => 'pending', 'show_publicly' => false,
                    'suggested_by' => $s->author_role . ':' . $s->author_name,
                ])->save();
            }
            $row = self::seat($s, $reviewer, 'suggested');
            $reviewer->status === 'approved' ? self::invite($row) : $row->update(['status' => 'pending_approval']);
        }

        self::fill($s);
    }

    /** Draw random internal reviewers until the panel has SIZE active seats. Returns how many were added. */
    public static function fill(Submission $s): int
    {
        $taken = $s->reviews()->pluck('reviewer_id')->all();   // never re-invite someone who declined
        $open = self::SIZE - $s->reviews()->whereIn('status', self::ACTIVE)->count();
        if ($open <= 0) {
            return 0;
        }

        $picks = Reviewer::approved()->internal()->whereNotIn('id', $taken)->inRandomOrder()->limit($open)->get();
        foreach ($picks as $reviewer) {
            self::invite(self::seat($s, $reviewer, 'random'));
        }
        if ($picks->count() && $s->status === 'submitted') {
            $s->update(['status' => 'under_review']);
        }

        return $picks->count();
    }

    /** Admin approved an outside reviewer's CV: they join the pool and get their invitation. */
    public static function approveExternal(Reviewer $reviewer): void
    {
        $reviewer->update(['status' => 'approved', 'approved_at' => now()]);
        $reviewer->reviews()->where('status', 'pending_approval')->get()->each(fn ($r) => self::invite($r));
    }

    /** Admin rejected an outside reviewer: their seats go back to the random draw. */
    public static function rejectExternal(Reviewer $reviewer): void
    {
        $reviewer->update(['status' => 'rejected']);
        foreach ($reviewer->reviews()->where('status', 'pending_approval')->with('submission')->get() as $r) {
            $r->update(['status' => 'declined', 'responded_at' => now()]);
            self::fill($r->submission);
        }
    }

    /** Reviewer answered the email invitation. */
    public static function respond(SubmissionReview $r, bool $accept): void
    {
        if ($r->status !== 'invited') {
            return;
        }
        $r->update($accept
            ? ['status' => 'assigned', 'responded_at' => now(), 'assigned_at' => now(), 'due_at' => now()->addDays(self::DUE_DAYS)]
            : ['status' => 'declined', 'responded_at' => now()]);

        if (! $accept) {
            self::fill($r->submission);
        }
    }

    /** Send (or re-send) the email invitation for a seat. */
    public static function invite(SubmissionReview $r): void
    {
        $r->update([
            'status' => 'invited', 'invited_at' => now(), 'invite_token' => $r->invite_token ?: Str::random(40),
            'conflict_of_interest' => false, 'show_on_article' => false,
        ]);
        $s = $r->submission;
        $reviewer = $r->reviewer;

        MockEmail::send(
            $reviewer->name,
            $reviewer->email ?: 'reviewer@example.com',
            __('Invitation to review: “:title”', ['title' => $s->title]),
            __("Dear :name,\n\nWerta invites you to review a manuscript in :field. The review is double-blind: you will not see the author's name, and your name will never be shown to the author or to readers.\n\nTitle: :title\nAbstract: :abstract\n\nIf you accept, please return your evaluation within :days days. Choose Accept or Decline below. Decline if you have a conflict of interest or the topic is outside your expertise.\n\nThank you,\nWerta Editorial Office", [
                'name' => $reviewer->name,
                'field' => __($s->category_label ?? 'General'),
                'title' => $s->title,
                'abstract' => $s->abstract ?: __('Not provided.'),
                'days' => self::DUE_DAYS,
            ]),
            'review_invite',
            $r->invite_token,
        );
    }

    /** @return array{size:int, completed:int, accepted:int, invited:int, pending:int, declined:int, ready:bool} */
    public static function progress(Submission $s): array
    {
        $counts = $s->reviews()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $completed = (int) ($counts['completed'] ?? 0);

        return [
            'size'      => self::SIZE,
            'completed' => $completed,
            'accepted'  => (int) ($counts['assigned'] ?? 0),
            'invited'   => (int) ($counts['invited'] ?? 0),
            'pending'   => (int) ($counts['pending_approval'] ?? 0),
            'declined'  => (int) ($counts['declined'] ?? 0),
            'ready'     => $completed >= self::SIZE,
        ];
    }

    private static function seat(Submission $s, Reviewer $reviewer, string $source): SubmissionReview
    {
        return SubmissionReview::firstOrCreate(
            ['submission_id' => $s->id, 'reviewer_id' => $reviewer->id],
            ['status' => 'invited', 'source' => $source, 'assigned_at' => now()],
        );
    }
}
