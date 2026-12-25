<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class RelatedProductController extends Controller
{
    public function edit(Product $product)
    {
        $this->authorize('update', $product);

        return view('app.related.edit', [
            'product' => $product,
            'chosen' => $product->related()->pluck('products.id')->all(),
            'others' => Product::whereKeyNot($product->id)->orderBy('name')->get(['id', 'name', 'category']),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $this->authorize('update', $product);
        $ids = $request->validate(['related' => ['nullable', 'array', 'max:12'], 'related.*' => ['uuid']])['related'] ?? [];
        // Only this business's products survive the lookup.
        $product->related()->sync(Product::whereIn('id', $ids)->whereKeyNot($product->id)->pluck('id')->all());
        AuditLogger::log('product.related', $product, [], ['count' => count($ids)]);

        return redirect()->route('app.products.index')->with('status', 'Related products saved.');
    }
}
