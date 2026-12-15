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
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('accounting.journal.show', $entry)->with('success', "Entry {$entry->number} posted.");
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
        $docs = Invoice::where('status', '!=', 'cancelled')->whereBetween('invoice_date', [$from, $to])->get()->groupBy('type');
        $notes = CreditNote::whereBetween('credit_date', [$from, $to])->with('invoice')->get()->groupBy(fn ($n) => $n->invoice->type);

        $side = fn (string $type) => [
            'net'  => Money::sub($sum($docs->get($type, collect()), 'subtotal'), $sum($notes->get($type, collect()), 'subtotal')),
            'vat'  => Money::sub($sum($docs->get($type, collect()), 'tax'), $sum($notes->get($type, collect()), 'tax')),
        ];
        $output = $side('customer');
        $input  = $side('vendor');

        return view('accounting.vat', compact('from', 'to', 'output', 'input') + ['payable' => Money::sub($output['vat'], $input['vat'])]);
    }

    public function trialBalance()
    {
        $rows = $this->accounting->trialBalance();

        return view('accounting.trial', compact('rows'));
    }
}
