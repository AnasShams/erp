{{-- Shared create form for sales and purchase orders.
     Expects: $action, $partners, $products, $warehouses, $priceField (unit_price|unit_cost), $priceSource (sale_price|cost_price), $partnerLabel --}}
<form class="card" method="POST" action="{{ $action }}">
    @csrf
    <div class="row" style="max-width:900px">
        <div>
            <label>{{ $partnerLabel }}</label>
            <select name="partner_id" required>
                <option value="">{{ __('Choose...') }}</option>
                @foreach ($partners as $p)<option value="{{ $p->id }}" @selected(old('partner_id') == $p->id)>{{ $p->name }}</option>@endforeach
            </select>
            @error('partner_id')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div>
            <label>{{ __('Warehouse') }}</label>
            <select name="warehouse_id" required>
                @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->code }} · {{ $w->name }}</option>@endforeach
            </select>
        </div>
        <div><label>{{ __('Date') }}</label><input type="date" name="order_date" value="{{ old('order_date', now()->toDateString()) }}" required></div>
        <div><label>{{ __('Notes') }}</label><input name="notes" value="{{ old('notes') }}"></div>
    </div>

    <h2 style="margin-top:18px">{{ __('Lines') }}</h2>
    @error('lines')<div class="err">{{ $message }}</div>@enderror
    @foreach ($errors->get('lines.*') as $messages)@foreach ($messages as $m)<div class="err">{{ $m }}</div>@endforeach @endforeach
    <div class="scroll"><table>
        <thead><tr><th style="width:42%">{{ __('Product') }}</th><th>{{ __('Quantity') }}</th><th>{{ $priceField === 'unit_price' ? __('Unit price') : __('Unit cost') }}</th><th class="num">{{ __('Line total') }}</th><th></th></tr></thead>
        <tbody id="lines"></tbody>
        <tfoot><tr><td colspan="3" class="num">{{ __('Total') }}</td><td class="num" id="grand">0.00</td><td></td></tr></tfoot>
    </table></div>
    <p><button type="button" class="btn ghost" id="add-line">{{ __('+ Add line') }}</button></p>
    <p class="actions"><button class="btn" type="submit">{{ __('Save as draft') }}</button><a class="btn ghost" href="{{ url()->previous() }}">{{ __('Cancel') }}</a></p>
</form>

<template id="line-tpl">
    <tr>
        <td>
            <select name="lines[__i__][product_id]" class="product" required>
                <option value="">{{ __('Choose...') }}</option>
                @foreach ($products as $p)<option value="{{ $p->id }}" data-price="{{ $p->getAttribute($priceSource) }}">{{ $p->sku }} · {{ $p->name }}</option>@endforeach
            </select>
        </td>
        <td><input type="number" step="0.001" min="0.001" name="lines[__i__][quantity]" class="qty" value="1" required></td>
        <td><input type="number" step="0.01" min="0" name="lines[__i__][{{ $priceField }}]" class="price" value="0" required></td>
        <td class="num line-total">0.00</td>
        <td><button type="button" class="btn danger sm remove">x</button></td>
    </tr>
</template>

@push('scripts')
<script>
(function () {
    var body = document.getElementById('lines');
    var tpl = document.getElementById('line-tpl').innerHTML;
    var counter = 0;

    function recalc() {
        var grand = 0;
        body.querySelectorAll('tr').forEach(function (tr) {
            var t = (parseFloat(tr.querySelector('.qty').value) || 0) * (parseFloat(tr.querySelector('.price').value) || 0);
            tr.querySelector('.line-total').textContent = t.toFixed(2);
            grand += t;
        });
        document.getElementById('grand').textContent = grand.toFixed(2);
    }

    function addLine() {
        body.insertAdjacentHTML('beforeend', tpl.split('__i__').join(counter++));
        recalc();
    }

    body.addEventListener('change', function (e) {
        if (e.target.classList.contains('product')) {
            var opt = e.target.options[e.target.selectedIndex];
            e.target.closest('tr').querySelector('.price').value = opt.dataset.price || 0;
        }
        recalc();
    });
    body.addEventListener('input', recalc);
    body.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove')) {
            e.target.closest('tr').remove();
            recalc();
        }
    });
    document.getElementById('add-line').addEventListener('click', addLine);
    addLine();
})();
</script>
@endpush
