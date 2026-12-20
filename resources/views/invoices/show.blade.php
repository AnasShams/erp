@extends('layouts.app')
@section('title', $invoice->number)
@section('content')
<div class="bar">
    <h1>{{ $invoice->number }} @include('partials.status', ['status' => $invoice->display_status])</h1>
    <a class="btn ghost" href="{{ route('invoices.print', $invoice) }}" target="_blank">Print / PDF</a>
    @if ($invoice->status === 'posted' && (float) $invoice->paid < 0.005 && auth()->user()->can('invoice.void'))
        <form method="POST" action="{{ route('invoices.void', $invoice) }}" onsubmit="return confirm('Void this document and reverse its accounting entry?')">@csrf<button class="btn danger">Void {{ $invoice->type === 'customer' ? 'invoice' : 'bill' }}</button></form>
    @endif
</div>
<div class="cols">
    <div class="card">
        <dl class="kv">
            <dt>Type</dt><dd>{{ $invoice->type === 'customer' ? 'Customer invoice' : 'Vendor bill' }}</dd>
            <dt>Partner</dt><dd>{{ $invoice->partner->name }}</dd>
            <dt>Date</dt><dd>{{ $invoice->invoice_date->format('Y-m-d') }}</dd>
            <dt>Due</dt><dd>{{ $invoice->due_date?->format('Y-m-d') }}</dd>
            @if ($invoice->salesOrder && auth()->user()->can('sales.view'))<dt>Sales order</dt><dd><a href="{{ route('sales.show', $invoice->salesOrder) }}">{{ $invoice->salesOrder->number }}</a></dd>@endif
            @if ($invoice->purchaseOrder && auth()->user()->can('purchase.view'))<dt>Purchase order</dt><dd><a href="{{ route('purchases.show', $invoice->purchaseOrder) }}">{{ $invoice->purchaseOrder->number }}</a></dd>@endif
            <dt>Amount before VAT</dt><dd>{{ number_format($invoice->subtotal, 2) }}</dd>
            <dt>VAT ({{ rtrim(rtrim($invoice->tax_rate, '0'), '.') ?: '0' }}%)</dt><dd>{{ number_format($invoice->tax, 2) }}</dd>
            <dt>Total</dt><dd>{{ number_format($invoice->total, 2) }}</dd>
            @if ((float) $invoice->credited > 0)<dt>Credited</dt><dd>{{ number_format($invoice->credited, 2) }}</dd>@endif
            <dt>Paid</dt><dd>{{ number_format($invoice->paid, 2) }}</dd>
            <dt>Balance</dt><dd><strong>{{ number_format($invoice->balance, 2) }}</strong></dd>
        </dl>
    </div>

    @if ($invoice->einvoice)
    @php $e = $invoice->einvoice; @endphp
    <div class="card">
        <h2>ZATCA e-invoice</h2>
        <p>@include('partials.status', ['status' => $e->status]) @if ($e->icv)<span class="muted">counter {{ $e->icv }}</span>@endif</p>
        @foreach (($e->response['messages'] ?? []) as $m)<div class="muted">{{ $m }}</div>@endforeach
        @if (in_array($e->status, ['pending', 'blocked', 'rejected'], true) && auth()->user()->can('invoice.void'))
            <form method="POST" action="{{ route('einvoice.retry', $e) }}">@csrf<button class="btn ghost sm" type="submit">Send again</button></form>
        @endif
    </div>
    @endif

    @if ($invoice->status === 'posted' && auth()->user()->can('invoice.pay'))
    <div class="card">
        <h2>{{ $invoice->type === 'customer' ? 'Register payment received' : 'Register payment made' }}</h2>
        <form method="POST" action="{{ route('invoices.pay', $invoice) }}">
            @csrf
            <div class="row">
                <div><label>Amount</label><input type="number" step="0.01" min="0.01" max="{{ $invoice->balance }}" name="amount" value="{{ old('amount', $invoice->balance) }}" required></div>
                <div><label>Date</label><input type="date" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" required></div>
                <div><label>Method</label><select name="method"><option value="bank">Bank</option><option value="cash">Cash</option></select></div>
                <div><label>Reference</label><input name="reference" value="{{ old('reference') }}"></div>
            </div>
            @foreach (['amount', 'payment_date', 'method'] as $f)@error($f)<div class="err">{{ $message }}</div>@enderror @endforeach
            <p><button class="btn ok" type="submit">Record payment</button></p>
        </form>
    </div>
    @endif
</div>

<div class="card scroll">
    <h2>Payments</h2>
    <table>
        <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th></th></tr></thead>
        <tbody>
        @forelse ($invoice->payments as $p)
            <tr class="{{ $p->reversed_at ? 'muted' : '' }}"><td>{{ $p->payment_date->format('Y-m-d') }}</td><td>{{ ucfirst($p->method) }}</td><td>{{ $p->reference }}</td><td class="num">{{ number_format($p->amount, 2) }}</td><td>@if ($p->reversed_at)<span class="badge cancelled">reversed</span>@elseif (auth()->user()->can('payment.reverse'))<form method="POST" action="{{ route('payments.reverse', $p) }}" onsubmit="return confirm('Reverse this payment?')">@csrf<button class="btn ghost sm">Reverse</button></form>@endif</td></tr>
        @empty
            <tr><td colspan="5" class="muted">No payments yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if ($invoice->status === 'posted' && auth()->user()->can('invoice.void'))
<div class="card">
    <h2>Credit note</h2>
    <form method="POST" action="{{ route('invoices.credit', $invoice) }}">
        @csrf
        <div class="row">
            <div><label>Amount before VAT</label><input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required></div>
            <div><label>Date</label><input type="date" name="credit_date" value="{{ old('credit_date', now()->toDateString()) }}" required></div>
            <div><label>Reason</label><input name="reason" value="{{ old('reason') }}" required></div>
        </div>
        @foreach (['amount', 'reason', 'credit_date'] as $f)@error($f)<div class="err">{{ $message }}</div>@enderror @endforeach
        <p class="muted">VAT is added at this document's rate. Goods coming back into stock are not handled here; adjust the stock separately.</p>
        <p><button class="btn" type="submit">Issue credit note</button></p>
    </form>
</div>
@endif
@if ($invoice->creditNotes->isNotEmpty())
<div class="card scroll"><h2>Credit notes</h2><table>
    <thead><tr><th>Number</th><th>Date</th><th>Reason</th><th class="num">Before VAT</th><th class="num">VAT</th><th class="num">Total</th></tr></thead>
    <tbody>@foreach ($invoice->creditNotes as $n)<tr><td>{{ $n->number }}</td><td>{{ $n->credit_date->format('Y-m-d') }}</td><td>{{ $n->reason }}</td><td class="num">{{ number_format($n->subtotal, 2) }}</td><td class="num">{{ number_format($n->tax, 2) }}</td><td class="num">{{ number_format($n->total, 2) }}</td></tr>@endforeach</tbody>
</table></div>
@endif
<p><a href="{{ route('invoices.index') }}">&larr; Back to invoices</a></p>
@endsection
