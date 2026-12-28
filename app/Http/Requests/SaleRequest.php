<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleRequest extends FormRequest
{
    /** @return array<string, array<int, string|\Stringable>> */
    public function rules(): array
    {
        return [
            'customer_id' => ['exclude_if:customer_id,new', 'nullable', 'integer', Rule::exists(Customer::class, 'id')],
            'customer_name' => ['exclude_unless:customer_id,new', 'required', 'string', 'max:255'],
            'fulfillment' => ['required', Rule::in([Sale::PICKUP, Sale::DELIVERY])],
            'delivery_address' => ['exclude_unless:fulfillment,delivery', 'required', 'string', 'max:1000'],
            'items' => ['required', 'array', 'list', 'min:1'],
            'items.*' => ['required', 'array'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,4294967295'],
            'items.*.line_discount' => ['nullable', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'status' => ['required', Rule::in([Sale::DRAFT, Sale::COMPLETED])],
            'quoted_total' => ['exclude_unless:status,completed', 'nullable', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'payment_method' => ['exclude_unless:status,completed', 'required', Rule::in([Payment::CASH, Payment::GCASH, Payment::CARD])],
            'cash_received' => [
                'exclude_unless:status,completed', 'exclude_unless:payment_method,cash',
                'nullable', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D',
            ],
            'reference_no' => ['exclude_unless:status,completed', 'nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one product.',
            'items.*.product_id.required' => 'Select a product for item :position.',
            'items.*.product_id.distinct' => 'Each product can appear once. Combine its quantities on one line.',
            'items.*.quantity.integer' => 'Enter a whole number for item :position.',
            'items.*.quantity.between' => 'Enter a positive quantity for item :position.',
            'items.*.line_discount.regex' => 'Enter a non-negative discount with up to two decimal places for item :position.',
            'quoted_total.regex' => 'Check the quantities and discounts. The total must be between ₱0.00 and ₱9,999,999,999.99.',
            'cash_received.regex' => 'Enter a non-negative cash amount with up to two decimal places.',
        ];
    }
}
