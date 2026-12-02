<?php

namespace AdminDashboard\Http\Controllers;

use AdminDashboard\Models\Reviewer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Submissions\Support\ReviewPanel;
use Illuminate\Routing\Controller;

/** Verify and manage professional reviewers. */
class ReviewerManagementController extends Controller
{
    public function index(string $role, Request $request)
    {
        $tab = in_array($request->query('tab'), ['pending', 'approved', 'other'], true) ? $request->query('tab') : 'pending';

        $all = Reviewer::withCount([
            'reviews as assigned_count' => fn ($q) => $q->where('status', 'assigned'),
            'reviews as completed_count' => fn ($q) => $q->where('status', 'completed'),
        ])->orderBy('name')->get();

        $counts = [
            'pending'  => $all->where('status', 'pending')->count(),
            'approved' => $all->where('status', 'approved')->count(),
            'other'    => $all->whereIn('status', ['rejected', 'suspended'])->count(),
        ];
        $reviewers = match ($tab) {
            'approved' => $all->where('status', 'approved'),
            'other'    => $all->whereIn('status', ['rejected', 'suspended']),
            default    => $all->where('status', 'pending'),
        };

        return view('admindashboard::reviewers', compact('role', 'reviewers', 'counts', 'tab'));
    }

    public function approve(Reviewer $reviewer)
    {
        if ($reviewer->isExternal() && $reviewer->status === 'pending') {
            // Outside reviewer suggested by an author: approve the CV, then send the invitation email.
            ReviewPanel::approveExternal($reviewer);

            return back()->with('success', __(':name was approved and has been emailed an invitation to review.', ['name' => $reviewer->name]));
        }
        $reviewer->update(['status' => 'approved', 'approved_at' => $reviewer->approved_at ?? now()]);

        return back()->with('success', __(':name is now a verified reviewer.', ['name' => $reviewer->name]));
    }

    /** Outside reviewer's CV (private disk, admins only). */
    public function cv(Reviewer $reviewer)
    {
        abort_unless($reviewer->cv_path && Storage::disk('local')->exists($reviewer->cv_path), 404);

        return Storage::disk('local')->response($reviewer->cv_path, Str::slug($reviewer->name) . '-cv.' . pathinfo($reviewer->cv_path, PATHINFO_EXTENSION));
    }

    public function reject(Reviewer $reviewer)
    {
        if ($reviewer->isExternal() && $reviewer->status === 'pending') {
            ReviewPanel::rejectExternal($reviewer);   // their seat goes back to the random draw

            return back()->with('success', __(':name was not approved. Their seat will be filled at random.', ['name' => $reviewer->name]));
        }
        $reviewer->update(['status' => 'rejected']);

        return back()->with('success', __(':name\'s application was rejected.', ['name' => $reviewer->name]));
    }

    public function suspend(Reviewer $reviewer)
    {
        $reviewer->update(['status' => 'suspended']);

        return back()->with('success', __(':name was suspended and can no longer review.', ['name' => $reviewer->name]));
    }
}
