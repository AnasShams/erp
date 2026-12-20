<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use Illuminate\Http\Request;

class PartnerController extends Controller
{
    public function index(Request $request)
    {
        $partners = Partner::query()
            ->when($request->q, fn ($q, $s) => $q->where('name', 'ilike', "%{$s}%"))
            ->when($request->type, fn ($q, $t) => $q->where('type', $t))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('partners.index', compact('partners'));
    }

    public function create()
    {
        return view('partners.form', ['partner' => new Partner(['type' => 'customer', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        Partner::create($this->validated($request));

        return redirect()->route('partners.index')->with('success', 'Partner created.');
    }

    public function edit(Partner $partner)
    {
        return view('partners.form', compact('partner'));
    }

    public function update(Request $request, Partner $partner)
    {
        $partner->update($this->validated($request));

        return redirect()->route('partners.index')->with('success', 'Partner updated.');
    }

    public function destroy(Partner $partner)
    {
        if ($partner->salesOrders()->exists() || $partner->purchaseOrders()->exists()) {
            return back()->with('error', 'This partner has orders. Disable it instead of deleting it.');
        }

        $partner->delete();

        return redirect()->route('partners.index')->with('success', 'Partner deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'    => 'required|string|max:255',
            'type'    => 'required|in:customer,supplier,both',
            'email'   => 'nullable|email|max:255',
            'phone'   => 'nullable|string|max:50',
            'address' => 'nullable|string|max:1000',
            'vat_number'      => ['nullable', 'regex:/^3\d{13}3$/'],
            'id_scheme'       => 'nullable|in:TIN,CRN,MOM,MLS,700,SAG,NAT,GCC,IQA,PAS,OTH',
            'id_number'       => 'nullable|alpha_num|max:30',
            'street'          => 'nullable|string|max:255',
            'building_number' => ['nullable', 'regex:/^\d{4}$/'],
            'district'        => 'nullable|string|max:255',
            'city'            => 'nullable|string|max:255',
            'postal_code'     => ['nullable', 'regex:/^\d{5}$/'],
            'additional_number' => ['nullable', 'regex:/^\d{4}$/'],
            'region'          => 'nullable|string|max:255',
            'country'         => 'nullable|alpha|size:2',
        ], [
            'vat_number.regex'      => 'A Saudi VAT number has 15 digits, starting and ending with 3.',
            'building_number.regex' => 'A Saudi building number has 4 digits.',
            'postal_code.regex'     => 'A Saudi postal code has 5 digits.',
            'additional_number.regex' => 'The additional number has 4 digits.',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['is_business'] = $request->boolean('is_business');
        $data['country'] = strtoupper($data['country'] ?? 'SA');

        return $data;
    }
}
