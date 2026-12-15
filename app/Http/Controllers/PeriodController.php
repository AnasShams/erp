<?php

namespace App\Http\Controllers;

use App\Models\PeriodClosing;
use Illuminate\Http\Request;

/** Closing the books: after this, nothing can be posted on or before the chosen date. Every change is kept. */
class PeriodController extends Controller
{
    public function index()
    {
        return view('accounting.periods', ['closedThrough' => PeriodClosing::closedThrough(), 'history' => PeriodClosing::with('user')->latest('created_at')->latest('id')->limit(30)->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['closed_through' => 'nullable|date|before:today', 'note' => 'nullable|string|max:200']);
        PeriodClosing::create(['closed_through' => $data['closed_through'] ?? null, 'note' => $data['note'] ?? null, 'user_id' => $request->user()->id]);

        return back()->with('success', ($data['closed_through'] ?? null) ? "Books closed through {$data['closed_through']}." : 'All periods reopened.');
    }
}
