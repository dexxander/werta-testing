<?php

namespace Tests\Feature;

use AdminDashboard\Models\Reviewer;
use App\Models\MockEmail;
use Articles\Support\MockBilling as MB;
use Articles\Support\MoneyFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Submissions\Database\Seeders\SubmissionSeeder;
use Submissions\Models\Submission;
use Submissions\Support\ReviewPanel;
use Tests\TestCase;

/** Anonymous 5-reviewer panel, outside reviewer approval, email invitations, money flow and AI summary. */
class ReviewPanelMoneyFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $client = ['client_logged_in' => true, 'client_profile' => ['username' => 'Client User', 'picture' => 'bi-person-circle']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SubmissionSeeder::class);
        config(['dev.demo_login' => true]);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    public function test_submission_builds_a_panel_of_five_with_suggestions(): void
    {
        Storage::fake('local');
        $lim = Reviewer::where('email', 'lim.weijie@example.com')->firstOrFail();

        $this->withSession($this->client)->post('/submissions', [
            'title' => 'Panel Test Paper', 'category' => 'education', 'visibility' => 'public', 'access_type' => 'free',
            'content' => "## Who this guide is for\n\nParents.\n\n## Key points\n\n- One\n- Two",
            'suggested_reviewers' => [$lim->id],
            'external' => [['name' => 'Dr. Outside Person', 'position' => 'Lecturer', 'title' => 'Dr.', 'institution' => 'Some University',
                'email' => 'outside@example.com', 'phone' => '012', 'cv' => UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf')]],
        ])->assertRedirect(route('submissions.index'));

        $paper = Submission::where('title', 'Panel Test Paper')->firstOrFail();
        $p = ReviewPanel::progress($paper);
        $this->assertSame(4, $p['invited']);            // Lim + 3 random
        $this->assertSame(1, $p['pending']);            // outside reviewer waits for CV approval
        $this->assertSame('under_review', $paper->status);
        $this->assertSame(2, $paper->reviews()->where('source', 'suggested')->count());

        $outside = Reviewer::where('email', 'outside@example.com')->firstOrFail();
        $this->assertSame('external', $outside->origin);
        $this->assertSame('pending', $outside->status);
        Storage::disk('local')->assertExists($outside->cv_path);
        $this->assertSame(4, MockEmail::where('subject', 'like', '%Panel Test Paper%')->count());

        // Admin approves the CV → invitation email goes out.
        $this->withSession(['staff_role' => 'admin'])->post('/admin/reviewers/' . $outside->id . '/approve')->assertRedirect();
        $this->assertSame('approved', $outside->fresh()->status);
        $this->assertSame(5, ReviewPanel::progress($paper)['invited']);
        $this->assertTrue(MockEmail::where('to_email', 'outside@example.com')->exists());
    }

    public function test_more_than_two_suggestions_is_rejected(): void
    {
        $ids = Reviewer::approved()->internal()->limit(3)->pluck('id')->all();
        $this->withSession($this->client)->post('/submissions', [
            'title' => 'Too Many', 'category' => 'education', 'visibility' => 'public', 'access_type' => 'free',
            'content' => 'Body', 'suggested_reviewers' => $ids,
        ])->assertSessionHasErrors();
        $this->assertDatabaseMissing('submissions', ['title' => 'Too Many']);
    }

    public function test_rejecting_an_outside_reviewer_refills_the_seat(): void
    {
        $paper = Submission::where('slug', 'managing-exam-anxiety-a-students-guide')->firstOrFail();
        $farid = Reviewer::where('email', 'farid.hassan@example.com')->firstOrFail();
        $this->assertSame(1, ReviewPanel::progress($paper)['pending']);

        $this->withSession(['staff_role' => 'admin'])->post('/admin/reviewers/' . $farid->id . '/reject')->assertRedirect();
        $p = ReviewPanel::progress($paper);
        $this->assertSame(0, $p['pending']);
        $this->assertSame(5, $p['invited'] + $p['accepted'] + $p['completed']);
    }

    public function test_email_accept_and_decline_buttons(): void
    {
        $this->get('/demo/inbox')->assertOk()->assertSee('Invitation to review')->assertSee('Accept');
        $paper = Submission::where('slug', 'managing-exam-anxiety-a-students-guide')->firstOrFail();
        $invites = $paper->reviews()->where('status', 'invited')->get();
        $this->assertGreaterThanOrEqual(2, $invites->count());

        $accept = MockEmail::where('invite_token', $invites[0]->invite_token)->firstOrFail();
        $this->post('/demo/inbox/' . $accept->id . '/respond', ['answer' => 'accept'])->assertRedirect();
        $this->assertSame('assigned', $invites[0]->fresh()->status);
        $this->assertNotNull($invites[0]->fresh()->due_at);

        $before = $paper->reviews()->count();
        $decline = MockEmail::where('invite_token', $invites[1]->invite_token)->firstOrFail();
        $this->post('/demo/inbox/' . $decline->id . '/respond', ['answer' => 'decline'])->assertRedirect();
        $this->assertSame('declined', $invites[1]->fresh()->status);
        $this->assertSame($before + 1, $paper->reviews()->count());   // a new random reviewer took the seat
        $this->post('/demo/inbox/' . $decline->id . '/respond', ['answer' => 'accept'])->assertSessionHas('mock_error');
    }

    public function test_reviewer_must_accept_before_reviewing(): void
    {
        $paper = Submission::where('slug', 'the-science-of-teen-sleep-cycles')->firstOrFail();
        $invite = $paper->reviews()->where('status', 'invited')->firstOrFail();
        $session = ['reviewer_logged_in' => true, 'reviewer_id' => $invite->reviewer_id, 'reviewer_name' => 'x'];

        $this->withSession($session)->get('/reviewer/dashboard')->assertOk()->assertSee('Invitations');
        $this->get('/reviewer/reviews/' . $invite->id)->assertRedirect(route('reviewer.dashboard'));
        $this->post('/reviewer/reviews/' . $invite->id . '/respond', ['answer' => 'accept'])->assertRedirect();
        $this->get('/reviewer/reviews/' . $invite->id)->assertOk()->assertSee('Author hidden for blind review');
    }

    public function test_author_sees_panel_progress_without_reviewer_names(): void
    {
        $paper = Submission::where('slug', 'a-clients-journey-through-grief')->firstOrFail();
        $names = $paper->reviews()->with('reviewer')->get()->pluck('reviewer.name');
        $response = $this->withSession($this->client)->get('/submissions/' . $paper->id)->assertOk()
            ->assertSee('5 of 5 reviews completed')->assertSee('Reviewer 1');
        foreach ($names as $name) {
            $response->assertDontSee($name);
        }
    }

    public function test_money_flow_records_every_movement_and_balances(): void
    {
        $paper = Submission::where('slug', 'choosing-a-career-path-after-spm')->firstOrFail();
        $this->withSession($this->client)->post('/wallet/topup', ['pack' => 'single']);
        $this->post('/articles/' . $paper->slug . '/buy');

        $kinds = array_column(session('mock_billing.flows'), 'kind');
        foreach (['topup', 'gateway', 'sale', 'author_share'] as $k) {
            $this->assertContains($k, $kinds);
        }

        $s = MoneyFlow::summary();
        // Bank balance minus everything Werta owes = Werta's own earnings.
        $this->assertSame($s['net'], $s['bank'] - $s['obligations']);
        $this->assertSame(MB::AUTHOR_PER_COPY, collect(session('mock_billing.flows'))->firstWhere('kind', 'author_share')['amount']);

        $this->withSession(['staff_role' => 'admin'])->get('/admin/money-flow')->assertOk()
            ->assertSee('How money moves')->assertSee('Choosing a Career Path After SPM')->assertSee('This session');
        $this->get('/admin/money-flow?kind=reviewer_fee')->assertOk()->assertSee('Review completed');
    }

    public function test_ai_summary_hides_key_points_until_unlocked(): void
    {
        $slug = 'study-skills-that-actually-stick';
        $this->get('/articles/' . $slug)->assertOk()->assertSee('AI summary')->assertSee('In short')
            ->assertSee('Unlock the paper to see its key points')->assertDontSee('What you can do');

        $this->withSession($this->client)->post('/wallet/topup', ['pack' => 'single']);
        $this->post('/articles/' . $slug . '/buy');
        $this->get('/articles/' . $slug)->assertOk()->assertSee('Key points')
            ->assertSee('Re-reading and highlighting feel productive')->assertDontSee('Unlock the paper to see its key points');
    }
}
