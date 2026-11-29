@extends('layouts.app')
@section('title', 'Manual journal entry')
@section('content')
<h1>Manual journal entry</h1>
<form class="card" method="POST" action="{{ route('accounting.journal.store') }}">
    @csrf
    <div class="row" style="max-width:640px">
        <div><label>Date</label><input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" required></div>
        <div><label>Memo</label><input name="memo" value="{{ old('memo') }}" required></div>
    </div>
    @foreach (['date', 'memo', 'lines'] as $f)@error($f)<div class="err">{{ $message }}</div>@enderror @endforeach
    @foreach ($errors->get('lines.*') as $messages)@foreach ($messages as $m)<div class="err">{{ $m }}</div>@endforeach @endforeach

    <div class="scroll"><table style="margin-top:14px">
        <thead><tr><th style="width:50%">Account</th><th>Debit</th><th>Credit</th><th></th></tr></thead>
        <tbody id="lines"></tbody>
        <tfoot><tr><td class="num">Totals</td><td class="num" id="td">0.00</td><td class="num" id="tc">0.00</td><td></td></tr></tfoot>
    </table></div>
    <p><button type="button" class="btn ghost" id="add-line">+ Add line</button></p>
    <p class="muted">Debits must equal credits. The entry is rejected otherwise.</p>
    <p class="actions"><button class="btn" type="submit">Post entry</button><a class="btn ghost" href="{{ route('accounting.journal') }}">Cancel</a></p>
</form>

<template id="line-tpl">
    <tr>
        <td><select name="lines[__i__][account]" required>
            <option value="">Choose...</option>
            @foreach ($accounts as $a)<option value="{{ $a->code }}">{{ $a->code }} · {{ $a->name }}</option>@endforeach
        </select></td>
        <td><input type="number" step="0.01" min="0" name="lines[__i__][debit]" class="debit" value=""></td>
        <td><input type="number" step="0.01" min="0" name="lines[__i__][credit]" class="credit" value=""></td>
        <td><button type="button" class="btn danger sm remove">x</button></td>
    </tr>
</template>

@push('scripts')
<script>
(function () {
    var body = document.getElementById('lines');
    var tpl = document.getElementById('line-tpl').innerHTML;
    var counter = 0;

    function sum(cls) {
        var s = 0;
        body.querySelectorAll(cls).forEach(function (i) { s += parseFloat(i.value) || 0; });
        return s.toFixed(2);
    }
    function recalc() {
        document.getElementById('td').textContent = sum('.debit');
        document.getElementById('tc').textContent = sum('.credit');
    }
    function addLine() { body.insertAdjacentHTML('beforeend', tpl.split('__i__').join(counter++)); }

    body.addEventListener('input', recalc);
    body.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove')) { e.target.closest('tr').remove(); recalc(); }
    });
    document.getElementById('add-line').addEventListener('click', addLine);
    addLine(); addLine();
})();
</script>
@endpush
@endsection
