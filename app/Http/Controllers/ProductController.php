<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::withOnHand()
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('sku', 'ilike', "%{$s}%")))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('products.index', compact('products'));
    }

    public function create()
    {
        return view('products.form', ['product' => new Product(['unit' => 'pcs', 'is_active' => true, 'tax_category' => 'standard'])]);
    }

    public function store(Request $request)
    {
        Product::create($this->validated($request));

        return redirect()->route('products.index')->with('success', 'Product created.');
    }

    public function edit(Product $product)
    {
        return view('products.form', compact('product'));
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->validated($request, $product));

        return redirect()->route('products.index')->with('success', 'Product updated.');
    }

    public function destroy(Product $product)
    {
        if ($product->stockMoves()->exists()) {
            return back()->with('error', 'This product has stock history. Disable it instead of deleting it.');
        }

        try {
            $product->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', 'This product is used on orders and cannot be deleted. Disable it instead.');
        }

        return redirect()->route('products.index')->with('success', 'Product deleted.');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'sku'           => ['required', 'string', 'max:50', Tenant::unique('products', 'sku')->ignore($product?->id)],
            'name'          => 'required|string|max:255',
            'unit'          => 'required|string|max:20',
            'sale_price'    => 'required|numeric|min:0',
            'reorder_level' => 'required|numeric|min:0',
            'tax_category'  => 'sometimes|in:standard,zero,exempt', // left out = unchanged (standard for a new product)
            // Cost is normally maintained by purchasing (weighted average); this is for initial setup.
            'cost_price'    => 'nullable|numeric|min:0',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        // The average cost is maintained by purchasing; an edit never overwrites it.
        if ($product) {
            unset($data['cost_price']);
        } else {
            $data['cost_price'] ??= 0;
        }

        return $data;
    }
}
