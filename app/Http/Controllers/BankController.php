<?php

namespace App\Http\Controllers;

use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Bank reconciliation for the company's bank account: statement lines (CSV: date, description, amount) are matched
 * one to one with postings on that account. A match needs the same amount.
 * shortcut: one bank account per company (the "bank" account role), CSV only.
 */
class BankController extends Controller
{
    private function bankLines()
    {
        return JournalLine::whereHas('account', fn ($q) => $q->where('code', Tenant::account('bank')))->with('entry');
    }

    private function net(JournalLine $l): string
    {
        return Money::sub($l->debit, $l->credit);
    }

    public function index()
    {
        $taken = BankStatementLine::whereNotNull('journal_line_id')->select('journal_line_id');

        return view('accounting.bank', [
            'statement' => BankStatementLine::whereNull('journal_line_id')->orderBy('line_date')->limit(300)->get(),
            'ledger'    => $this->bankLines()->whereNotIn('id', $taken)->get()->sortBy('entry.date')->take(300),
            'matched'   => BankStatementLine::whereNotNull('journal_line_id')->with('journalLine.entry')->latest('matched_at')->limit(20)->get(),
        ]);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|max:1024|mimes:csv,txt']);
        $content = file_get_contents($request->file('file')->getRealPath());
        $batch = sha1($content);
        if (BankStatementLine::where('batch', $batch)->exists()) {
            return back()->with('error', 'This file has already been imported.');
        }

        $rows = [];
        foreach (preg_split('/\r\n|\n|\r/', trim($content)) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            [$date, $description, $amount] = array_pad(str_getcsv($line), 3, null);
            $ts = strtotime((string) $date);
            if ($ts === false || ! is_numeric(str_replace(',', '', (string) $amount))) {
                if ($i === 0) {
                    continue;                                   // a header row
                }

                return back()->with('error', 'Line '.($i + 1).' is not "date, description, amount". Nothing was imported.');
            }
            $rows[] = ['batch' => $batch, 'line_date' => date('Y-m-d', $ts), 'description' => mb_substr((string) $description, 0, 255), 'amount' => Money::round(str_replace(',', '', $amount))];
        }
        if ($rows === [] || count($rows) > 2000) {
            return back()->with('error', 'The file has no lines, or more than 2000.');
        }

        DB::transaction(fn () => collect($rows)->each(fn ($r) => BankStatementLine::create($r)));

        return back()->with('success', count($rows).' statement lines imported.');
    }

    /** Pairs lines with the same amount, nearest date within 7 days, each ledger line used once. */
    public function autoMatch()
    {
        $taken = BankStatementLine::whereNotNull('journal_line_id')->select('journal_line_id');
        $pool = $this->bankLines()->whereNotIn('id', $taken)->get();
        $count = 0;

        foreach (BankStatementLine::whereNull('journal_line_id')->orderBy('line_date')->get() as $line) {
            $best = $pool->filter(fn ($l) => Money::cmp($this->net($l), $line->amount) === 0 && abs($l->entry->date->diffInDays($line->line_date)) <= 7)
                ->sortBy(fn ($l) => abs($l->entry->date->diffInDays($line->line_date)))->first();
            if ($best) {
                $line->update(['journal_line_id' => $best->id, 'matched_at' => now()]);
                $pool = $pool->reject(fn ($l) => $l->id === $best->id);
                $count++;
            }
        }

        return back()->with('success', __(':count lines matched.', ['count' => $count]));
    }

    public function match(Request $request, BankStatementLine $line)
    {
        $data = $request->validate(['journal_line_id' => ['required', Tenant::exists('journal_lines')]]);
        abort_if($line->journal_line_id, 422);

        $ledger = $this->bankLines()->find($data['journal_line_id']);
        if (! $ledger || BankStatementLine::where('journal_line_id', $ledger->id)->exists()) {
            return back()->with('error', 'That posting is not an open bank line.');
        }
        if (Money::cmp($this->net($ledger), $line->amount) !== 0) {
            return back()->with('error', 'The amounts differ. A match needs the same amount.');
        }
        $line->update(['journal_line_id' => $ledger->id, 'matched_at' => now()]);

        return back()->with('success', 'Matched.');
    }

    public function unmatch(BankStatementLine $line)
    {
        $line->update(['journal_line_id' => null, 'matched_at' => null]);

        return back()->with('success', 'Match removed.');
    }
}
