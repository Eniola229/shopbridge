<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Upload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product ? $this->user()->can('update', $product) : $this->user()->can('create', Product::class);
    }

    public function rules(): array
    {
        $business = $this->user()->business()->id;
        $money = ['numeric', 'min:0', 'max:100000000'];

        return [
            'name' => ['required', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('products', 'sku')->where('business_id', $business)->ignore($this->route('product'))],
            'price' => ['required', ...$money],
            'compare_at' => ['nullable', ...$money, 'gt:price'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'low_stock' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['string', Rule::in(Upload::where('purpose', 'product')->whereNotNull('verified_at')->pluck('r2_key'))],
            'variants' => ['nullable', 'array', 'max:100'],
            'variants.*.id' => ['nullable', 'string', 'max:120'],
            'variants.*.stock_was' => ['nullable', 'integer', 'min:0'],
            'stock_was' => ['nullable', 'integer', 'min:0'],
            'variants.*.name' => ['required', 'string', 'max:120', 'distinct'],
            'variants.*.price' => ['nullable', ...$money],
            'variants.*.stock' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', Rule::in(['draft', 'active'])],
            'type' => ['required', Rule::in(['physical', 'digital'])],
            'weight_grams' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'length_cm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'width_cm' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'height_cm' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return ['compare_at.gt' => 'The old price must be higher than the selling price.', 'sku.unique' => 'Another product already uses this SKU.'];
    }

    /** Form values turned into database columns. Money is stored in minor units. */
    public function columns(): array
    {
        $d = $this->validated();
        $minor = fn ($v) => $v === null || $v === '' ? null : (int) round($v * 100);

        return [
            'name' => $d['name'],
            'category' => $d['category'] ?? null,
            'description' => $d['description'] ?? null,
            'sku' => $d['sku'] ?? null,
            'price_minor' => $minor($d['price']),
            'compare_at_minor' => $minor($d['compare_at'] ?? null),
            'stock' => $d['stock'] ?? null,
            'low_stock' => $d['low_stock'] ?? null,
            'images' => array_values($d['images'] ?? []),
            'variants' => array_values(array_map(fn ($v) => [
                'id' => ($v['id'] ?? null) ?: (string) \Illuminate\Support\Str::uuid(),
                'name' => $v['name'],
                'price_minor' => $minor($v['price'] ?? null),
                'stock' => isset($v['stock']) ? (int) $v['stock'] : null,
            ], $d['variants'] ?? [])),
            'status' => $d['status'],
            'type' => $d['type'],
            // A digital product has nothing to weigh or measure.
            ...collect(['weight_grams', 'length_cm', 'width_cm', 'height_cm'])->mapWithKeys(fn ($k) => [$k => $d['type'] === 'digital' ? null : ($d[$k] ?? null)])->all(),
        ];
    }
}
