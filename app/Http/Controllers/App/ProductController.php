<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return view('app.products.index', [
            'products' => Product::where('name', 'like', $term)->latest()->paginate(20)->withQueryString(),
            'total' => Product::count(),
        ]);
    }

    public function create()
    {
        return $this->form(new Product(['status' => 'active', 'currency' => auth()->user()->business()->currency]));
    }

    public function store(ProductRequest $request)
    {
        $product = Product::create($request->columns() + ['currency' => $request->user()->business()->currency]);
        AuditLogger::log('product.created', $product);

        return redirect()->route('app.products.index')->with('status', $product->name.' is saved.');
    }

    public function edit(Product $product)
    {
        return $this->form($product);
    }

    public function update(ProductRequest $request, Product $product)
    {
        $before = $product->only(['price_minor', 'status']);
        $product->update($request->columns());
        AuditLogger::log('product.updated', $product, $before, $product->only(['price_minor', 'status']));

        return redirect()->route('app.products.index')->with('status', $product->name.' is saved.');
    }

    public function destroy(Product $product)
    {
        AuditLogger::log('product.deleted', $product);
        // Free the SKU so it can be used again.
        $product->update(['sku' => null]);
        $product->delete();

        return back()->with('status', 'Product deleted.');
    }

    private function form(Product $product)
    {
        return view('app.products.form', [
            'product' => $product,
            'categories' => Product::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }
}
