<?php

namespace App\Http\Requests;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => Str::upper($this->input('sku'))]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string|\Stringable>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['bail', 'required', 'string', 'max:255', Rule::unique(Product::class)->ignore($this->route('product'))],
            'model' => ['nullable', 'string', 'max:255'],
            'category_id' => ['required', 'integer', Rule::exists(Category::class, 'id')],
            'brand_id' => ['nullable', 'integer', Rule::exists(Brand::class, 'id')],
            'unit_id' => ['required', 'integer', Rule::exists(Unit::class, 'id')],
            'selling_price' => ['bail', 'required', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'],
            'reorder_level' => ['required', 'integer', 'between:0,4294967295'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'sku' => 'SKU',
            'category_id' => 'category',
            'brand_id' => 'brand',
            'unit_id' => 'unit',
            'is_active' => 'status',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sku.unique' => 'This SKU is already in use or reserved by a deleted product.',
            'selling_price.decimal' => 'Enter a price with up to two decimal places.',
        ];
    }
}
