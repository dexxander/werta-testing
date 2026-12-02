<?php

namespace AdminDashboard\Http\Controllers;

use Articles\Support\MoneyFlow;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** DEMO ONLY: every money movement between readers, Werta, authors, reviewers and the gateway. */
class MoneyFlowController extends Controller
{
    public function index(string $role, Request $request)
    {
        $entries = MoneyFlow::entries();
        $summary = MoneyFlow::summary($entries);

        $kind = array_key_exists($request->query('kind'), MoneyFlow::KINDS) ? $request->query('kind') : null;
        $journal = collect($entries)->when($kind, fn ($c) => $c->where('kind', $kind))->values();

        return view('admindashboard::money-flow', compact('role', 'summary', 'journal', 'kind'));
    }
}
