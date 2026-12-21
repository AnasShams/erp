<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesActions;
use App\Models\Account;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Services\AccountingService;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;

class AccountingController extends Controller
{
    use HandlesActions;

    public function __construct(private AccountingService $accounting)
    {
    }

    public function accounts()
    {
        return view('accounting.accounts', ['rows' => $this->accounting->trialBalance()]);
    }

    public function journal()
    {
        $entries = JournalEntry::withCount('lines')
            ->withSum('lines as total_debit', 'debit')
            ->latest('id')
            ->paginate(20);

        return view('accounting.journal', compact('entries'));
    }

    public function show(JournalEntry $entry)
    {
        $entry->load(['lines.account', 'user']);

        return view('accounting.entry', compact('entry'));
    }

    public function create()
    {
        return view('accounting.create', ['accounts' => Account::orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date'               => 'required|date',
            'memo'               => 'required|string|max:255',
            'lines'              => 'required|array|min:2',
            'lines.*.account'    => ['required', Tenant::exists('accounts', 'code')],
            'lines.*.debit'      => 'nullable|numeric|min:0',
            'lines.*.credit'     => 'nullable|numeric|min:0',
        ]);

        try {
            $entry = $this->accounting->post($data['memo'], $data['lines'], null, $data['date']);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', __($e->getMessage()));
        }

        return redirect()->route('accounting.journal.show', $entry)->with('success', __('Entry :number posted.', ['number' => $entry->number]));
    }

    /** Manual entries only. Entries made by a document are undone from that document. */
    public function reverse(JournalEntry $entry)
    {
        if ($entry->source_type) {
            return back()->with('error', 'This entry was created by a document. Undo it from that document instead.');
        }

        return $this->run(
            fn () => $this->accounting->reverse($entry, "Reversal of {$entry->number}"),
            "{$entry->number} reversed."
        );
    }

    /** VAT for a period from the documents themselves: output on customer invoices, input on vendor bills, less credit notes. Void documents are left out. */
    public function vat(Request $request)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to   = $request->input('to', now()->toDateString());

        $sum = fn ($rows, string $col) => $rows->reduce(fn ($t, $r) => Money::add($t, $r->$col), '0.00');
        $docs = Invoice::where('status', '!=', 'cancelled')->whereDate('invoice_date', '>=', $from)->whereDate('invoice_date', '<=', $to)->get()->groupBy('type');
        $notes = CreditNote::whereDate('credit_date', '>=', $from)->whereDate('credit_date', '<=', $to)->with('invoice')->get()->groupBy(fn ($n) => $n->invoice->type);

        $side = fn (string $type) => [
            'net'  => Money::sub($sum($docs->get($type, collect()), 'subtotal'), $sum($notes->get($type, collect()), 'subtotal')),
            'vat'  => Money::sub($sum($docs->get($type, collect()), 'tax'), $sum($notes->get($type, collect()), 'tax')),
        ];
        $output = $side('customer');
        $input  = $side('vendor');
        // Sales and purchases by VAT treatment, from the documents (credit notes are not split by treatment).
        $by = fn (string $type) => [
            'zero'     => $sum($docs->get($type, collect()), 'zero_rated_net'),
            'exempt'   => $sum($docs->get($type, collect()), 'exempt_net'),
            'standard' => Money::sub(Money::sub($sum($docs->get($type, collect()), 'subtotal'), $sum($docs->get($type, collect()), 'zero_rated_net')), $sum($docs->get($type, collect()), 'exempt_net')),
            'credits'  => $sum($notes->get($type, collect()), 'subtotal'),
        ];

        return view('accounting.vat', compact('from', 'to', 'output', 'input') + ['salesBy' => $by('customer'), 'purchasesBy' => $by('vendor')] + ['payable' => Money::sub($output['vat'], $input['vat'])]);
    }

    public function profitLoss(Request $request, AccountingService $accounting)
    {
        $from = $request->input('from', now()->startOfYear()->toDateString());
        $to   = $request->input('to', now()->toDateString());
        $rows = $accounting->balances($from, $to);

        $revenue  = $rows->where('type', 'revenue')->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'amount' => Money::sub($r->credit, $r->debit)])->values();
        $expenses = $rows->where('type', 'expense')->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'amount' => Money::sub($r->debit, $r->credit)])->values();
        $sum = fn ($c) => $c->reduce(fn ($t, $r) => Money::add($t, $r['amount']), '0.00');

        return view('accounting.profit-loss', compact('from', 'to', 'revenue', 'expenses') + ['profit' => Money::sub($sum($revenue), $sum($expenses))]);
    }

    /** Everything up to a date. Profit not yet closed into equity is shown as its own line so the sheet balances. */
    public function balanceSheet(Request $request, AccountingService $accounting)
    {
        $asOf = $request->input('as_of', now()->toDateString());
        $rows = $accounting->balances(null, $asOf);

        $section = fn (string $type, bool $debitNormal) => $rows->where('type', $type)->map(fn ($r) => [
            'code' => $r->code, 'name' => $r->name, 'amount' => $debitNormal ? Money::sub($r->debit, $r->credit) : Money::sub($r->credit, $r->debit),
        ])->values();
        $sum = fn ($c) => $c->reduce(fn ($t, $r) => Money::add($t, $r['amount']), '0.00');

        $assets = $section('asset', true);
        $liabilities = $section('liability', false);
        $equity = $section('equity', false);
        $profit = Money::sub($sum($section('revenue', false)), $sum($section('expense', true)));

        return view('accounting.balance-sheet', compact('asOf', 'assets', 'liabilities', 'equity', 'profit') + [
            'totalAssets' => $sum($assets),
            'totalOther'  => Money::add(Money::add($sum($liabilities), $sum($equity)), $profit),
        ]);
    }

    /** Who owes us (customer) or whom we owe (vendor), by how late the due date is. */
    public function ageing(Request $request)
    {
        $type = $request->input('type') === 'vendor' ? 'vendor' : 'customer';
        abort_unless(auth()->user()->can($type === 'vendor' ? 'invoice.view_vendor' : 'invoice.view_customer'), 403);
        $asOf = $request->input('as_of', now()->toDateString());

        $buckets = ['current' => __('Not due'), 'd30' => __('1 to 30 days'), 'd60' => __('31 to 60 days'), 'd90' => __('61 to 90 days'), 'over' => __('Over 90 days')];
        $rows = [];
        foreach (Invoice::with('partner')->where('type', $type)->where('status', 'posted')->whereDate('invoice_date', '<=', $asOf)->get() as $inv) {
            $late = $inv->due_date ? $inv->due_date->diffInDays($asOf, false) : 0;   // positive = days past due
            $b = $late <= 0 ? 'current' : ($late <= 30 ? 'd30' : ($late <= 60 ? 'd60' : ($late <= 90 ? 'd90' : 'over')));
            $r = &$rows[$inv->partner_id];
            $r ??= ['name' => $inv->partner->name] + array_fill_keys(array_keys($buckets), '0.00') + ['total' => '0.00'];
            $r[$b] = Money::add($r[$b], $inv->balance);
            $r['total'] = Money::add($r['total'], $inv->balance);
            unset($r);
        }
        $rows = collect($rows)->sortBy('name')->values();
        $totals = collect(array_keys($buckets + ['total' => 1]))->mapWithKeys(fn ($k) => [$k => $rows->reduce(fn ($t, $r) => Money::add($t, $r[$k]), '0.00')]);

        return view('accounting.ageing', compact('type', 'asOf', 'buckets', 'rows', 'totals'));
    }

    public function trialBalance()
    {
        $rows = $this->accounting->trialBalance();

        return view('accounting.trial', compact('rows'));
    }
}
