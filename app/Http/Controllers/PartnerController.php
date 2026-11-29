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
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
