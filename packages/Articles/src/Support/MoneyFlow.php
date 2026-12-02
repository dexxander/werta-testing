<?php

namespace Articles\Support;

use Submissions\Models\Submission;
use Submissions\Models\SubmissionReview;

/**
 * DEMO ONLY: one journal of every money movement, so the flow from reader to author is traceable.
 *
 * Parties: reader, gateway, werta, author, reviewer.
 * Every entry: [at, kind, desc, from, to, amount (sen), cash (bool: real money moved), paid (sen
 * of the amount paid with paid tokens, for token spends), ref, scope (opening|session)].
 *
 *   topup         reader  → werta     cash      Reader buys tokens. Werta now owes the reader those tokens.
 *   gateway       werta   → gateway   cash      3% card/FPX fee on every cash payment in.
 *   bonus         werta   → reader    no cash   Pack, promo or referral bonus tokens (a cost only when spent).
 *   sale          reader  → werta     tokens    Paper bought or gifted (50 tokens = RM 5).
 *   subscription  reader  → werta     tokens    Monthly plan (199 tokens = RM 19.90). Authors get nothing.
 *   author_share  werta   → author    owed      RM 1 per copy sold or gifted.
 *   publish_fee   author  → werta     cash      RM 80 after a premium paper is accepted.
 *   reviewer_fee  werta   → reviewer  owed      Proposed RM 40 per completed review (switch: MockBilling::REVIEWER_FEE_ON).
 *   withdrawal    werta   → author    cash      Author cashes out earnings.
 *
 * "opening" entries are estimated from the seeded data so the page is never empty;
 * "session" entries are recorded live as the demo is clicked through.
 */
class MoneyFlow
{
    private const KEY = 'mock_billing.flows';

    public const KINDS = [
        'topup'        => ['label' => 'Token top-up',        'from' => 'reader', 'to' => 'werta',    'cash' => true],
        'gateway'      => ['label' => 'Payment gateway fee', 'from' => 'werta',  'to' => 'gateway',  'cash' => true],
        'bonus'        => ['label' => 'Bonus tokens',        'from' => 'werta',  'to' => 'reader',   'cash' => false],
        'sale'         => ['label' => 'Paper sale',          'from' => 'reader', 'to' => 'werta',    'cash' => false],
        'subscription' => ['label' => 'Subscription',        'from' => 'reader', 'to' => 'werta',    'cash' => false],
        'author_share' => ['label' => 'Author share',        'from' => 'werta',  'to' => 'author',   'cash' => false],
        'publish_fee'  => ['label' => 'Publish fee',         'from' => 'author', 'to' => 'werta',    'cash' => true],
        'reviewer_fee' => ['label' => 'Reviewer honorarium', 'from' => 'werta',  'to' => 'reviewer', 'cash' => false],
        'withdrawal'   => ['label' => 'Author withdrawal',   'from' => 'werta',  'to' => 'author',   'cash' => true],
    ];

    public const PARTIES = [
        'reader'   => ['label' => 'Readers',         'icon' => 'bi-people'],
        'gateway'  => ['label' => 'Payment gateway', 'icon' => 'bi-credit-card'],
        'werta'    => ['label' => 'Werta',           'icon' => 'bi-bank'],
        'author'   => ['label' => 'Authors',         'icon' => 'bi-pen'],
        'reviewer' => ['label' => 'Reviewers',       'icon' => 'bi-patch-check'],
    ];

    /* ---------- recording (called from MockBilling and the reviewer portal) ---------- */

    public static function record(string $kind, string $desc, int $amount, ?int $paid = null, ?string $ref = null, ?string $who = null): void
    {
        if ($amount <= 0) {
            return;
        }
        $all = session(self::KEY, []);
        array_unshift($all, [
            'at' => now()->toDateTimeString(), 'kind' => $kind, 'desc' => $desc, 'amount' => $amount,
            'paid' => $paid ?? $amount, 'ref' => $ref, 'who' => $who, 'scope' => 'session',
        ]);
        session([self::KEY => array_slice($all, 0, 500)]);
    }

    /** Cash payment in (top-up or publish fee) plus the gateway's cut. */
    public static function cashIn(string $kind, string $desc, int $amount, ?string $ref = null, ?string $who = null): void
    {
        self::record($kind, $desc, $amount, null, $ref, $who);
        self::record('gateway', __('Gateway fee on :what', ['what' => $desc]), self::gatewayFee($amount), null, $ref);
    }

    /** Token spend on a paper (sale) or a subscription. $paidTokens = part paid with paid (not bonus) tokens. */
    public static function tokenSpend(string $kind, string $desc, int $tokens, int $paidTokens, ?string $ref = null, ?string $who = null): void
    {
        self::record($kind, $desc, MockBilling::tokensToSen($tokens), MockBilling::tokensToSen($paidTokens), $ref, $who);
    }

    /** Proposed honorarium for a completed review. */
    public static function reviewerFee(SubmissionReview $review): void
    {
        if (! MockBilling::REVIEWER_FEE_ON || $review->status !== 'completed') {
            return;
        }
        self::record('reviewer_fee', __('Review completed: :title', ['title' => $review->submission->title]),
            MockBilling::REVIEWER_FEE, null, 'review:' . $review->id, $review->reviewer?->name);
    }

    public static function gatewayFee(int $sen): int
    {
        return (int) round($sen * MockBilling::GATEWAY_RATE);
    }

    /* ---------- reading ---------- */

    /** Opening history (estimated from seeded data) + this session, newest first. */
    public static function entries(): array
    {
        $session = session(self::KEY, []);
        $entries = array_merge($session, self::opening($session));
        usort($entries, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return $entries;
    }

    /** Totals per kind, plus the balances that explain where every ringgit sits. */
    public static function summary(?array $entries = null): array
    {
        $entries ??= self::entries();
        $by = array_fill_keys(array_keys(self::KINDS), 0);
        $paidSpend = 0;
        foreach ($entries as $e) {
            $by[$e['kind']] += $e['amount'];
            if (in_array($e['kind'], ['sale', 'subscription'], true)) {
                $paidSpend += $e['paid'];
            }
        }
        $spend = $by['sale'] + $by['subscription'];

        $cashIn       = $by['topup'] + $by['publish_fee'];
        $revenue      = $paidSpend + $by['publish_fee'];                 // money Werta has earned
        $readerTokens = max(0, $by['topup'] - $paidSpend);               // paid tokens readers still hold
        $authorOwed   = max(0, $by['author_share'] - $by['withdrawal']);
        $net          = $revenue - $by['gateway'] - $by['author_share'] - $by['reviewer_fee'];
        $bank         = $cashIn - $by['gateway'] - $by['withdrawal'];

        return [
            'by'            => $by,
            'cash_in'       => $cashIn,
            'revenue'       => $revenue,
            'token_revenue' => $paidSpend,
            'bonus_used'    => $spend - $paidSpend,                      // tokens Werta gave away, now spent
            'reader_tokens' => $readerTokens,
            'author_owed'   => $authorOwed,
            'reviewer_owed' => $by['reviewer_fee'],
            'bank'          => $bank,
            'obligations'   => $readerTokens + $authorOwed + $by['reviewer_fee'],
            'net'           => $net,
        ];
    }

    /** Estimated history for papers and reviews that existed before this demo session. */
    private static function opening(array $session): array
    {
        $out = [];
        $g = MockBilling::globals();
        $recorded = array_column($session, 'ref');
        $at = fn ($date) => ($date ?? now()->subMonths(2))->toDateTimeString();

        $papers = Submission::where('access_type', 'paid')->where('status', 'published')->get();
        $salesValue = 0;
        foreach ($papers as $p) {
            $copies = DemoStats::baselineSales($p);
            $published = $p->submitted_at?->copy()->addDays(14);

            if (! isset($g['fees_paid'][$p->slug])) {
                $out[] = self::row('publish_fee', __('Publish fee: :title', ['title' => $p->title]), MockBilling::PUBLISH_FEE, null, $p->slug, $p->author_name, $at($published));
                $out[] = self::row('gateway', __('Gateway fee on publish fee: :title', ['title' => $p->title]), self::gatewayFee(MockBilling::PUBLISH_FEE), null, $p->slug, null, $at($published));
            }
            if ($copies > 0) {
                $value = $copies * MockBilling::articlePrice();
                $salesValue += $value;
                $out[] = self::row('sale', trans_choice(':count copy sold before this session: :title|:count copies sold before this session: :title', $copies, ['count' => $copies, 'title' => $p->title]), $value, $value, $p->slug, null, $at($published?->copy()->addDays(7)));
                $out[] = self::row('author_share', __('Author share (:count × :rm): :title', ['count' => $copies, 'rm' => MockBilling::rm(MockBilling::AUTHOR_PER_COPY), 'title' => $p->title]), $copies * MockBilling::AUTHOR_PER_COPY, null, $p->slug, $p->author_name, $at($published?->copy()->addDays(7)));
            }
        }
        if ($salesValue > 0) {
            // Readers had to top up to buy those copies (estimate: exactly enough tokens).
            $first = now()->subMonths(3)->startOfMonth()->toDateTimeString();
            $out[] = self::row('topup', __('Reader top-ups before this session (estimated)'), $salesValue, null, null, null, $first);
            $out[] = self::row('gateway', __('Gateway fee on earlier top-ups'), self::gatewayFee($salesValue), null, null, null, $first);
        }

        if (MockBilling::REVIEWER_FEE_ON) {
            $reviews = SubmissionReview::with(['submission', 'reviewer'])->where('status', 'completed')->get();
            foreach ($reviews as $r) {
                if (in_array('review:' . $r->id, $recorded, true) || ! $r->submission) {
                    continue;
                }
                $out[] = self::row('reviewer_fee', __('Review completed: :title', ['title' => $r->submission->title]), MockBilling::REVIEWER_FEE, null, 'review:' . $r->id, $r->reviewer?->name, $at($r->submitted_at));
            }
        }

        return $out;
    }

    private static function row(string $kind, string $desc, int $amount, ?int $paid, ?string $ref, ?string $who, string $at): array
    {
        return ['at' => $at, 'kind' => $kind, 'desc' => $desc, 'amount' => $amount, 'paid' => $paid ?? $amount, 'ref' => $ref, 'who' => $who, 'scope' => 'opening'];
    }
}
