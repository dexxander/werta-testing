<?php

namespace ReviewerDashboard\Http\Controllers;

use AdminDashboard\Models\Reviewer;
use App\Support\DemoAuth;
use App\Support\DevAuth;
use App\Support\SessionRoles;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Submissions\Models\Submission;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (DemoAuth::reviewer()) {
            return redirect()->route('reviewer.dashboard');
        }

        return view('reviewerdashboard::login');
    }

    public function login(Request $request)
    {
        // TODO: replace with real credentials (Auth::attempt) once reviewers have user accounts.
        // Demo: reviewer / reviewer signs in as the first approved reviewer.
        $devBypass = DevAuth::isBypassActive() && $request->has('dev_bypass');
        $valid = $request->input('username') === 'reviewer' && $request->input('password') === 'reviewer';

        if (! $devBypass && ! $valid) {
            return redirect()->route('reviewer.login')->with('error', 'Invalid username or password.');
        }

        $reviewer = Reviewer::approved()->orderBy('name')->first();
        if (! $reviewer) {
            return redirect()->route('reviewer.login')->with('error', 'No approved reviewer accounts yet. Run the seeders first.');
        }

        DemoAuth::loginAs('reviewer', $reviewer);
        if ($devBypass) {
            session(['dev_bypass_session' => true]);
        }

        return redirect()->route('reviewer.dashboard');
    }

    public function logout()
    {
        SessionRoles::clearAllRoles();
        session()->regenerate();

        return redirect('/');
    }
}
