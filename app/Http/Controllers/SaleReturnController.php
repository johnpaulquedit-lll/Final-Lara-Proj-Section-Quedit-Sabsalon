<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Sale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaleReturnController extends Controller
{
    public function __invoke(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate([
            'sale_item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
            'restock_qty' => ['required', 'integer', 'min:0', 'lte:quantity'],
            'refund_method' => ['required', Rule::in([Payment::CASH, Payment::GCASH, Payment::CARD])],
            'refund_ref' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'restock_qty.lte' => 'You cannot restock more units than were returned.',
        ]);

        DB::transaction(function () use ($request, $sale, $data): void {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            abort_unless($sale->status === Sale::COMPLETED, 403);

            $item = $sale->saleItems()->whereKey($data['sale_item_id'])->lockForUpdate()->firstOrFail();
            if ($data['quantity'] > $item->remainingQuantity()) {
                throw ValidationException::withMessages([
                    'quantity' => 'The return exceeds the remaining quantity for this item.',
                ]);
            }

            $amount = $item->refundFor((int) $data['quantity']);
            if ($amount->isNegative()) {
                throw ValidationException::withMessages(['quantity' => 'Check the previous refunds for this item.']);
            }

            $item->saleReturns()->create([
                'user_id' => $request->user()->id,
                'quantity' => $data['quantity'],
                'restock_qty' => $data['restock_qty'],
                'refund_amount' => (string) $amount,
                'refund_method' => $data['refund_method'],
                'refund_ref' => $data['refund_method'] === Payment::CASH ? null : ($data['refund_ref'] ?? null),
                'reason' => $data['reason'],
                'returned_at' => now(),
            ]);
        }, 3);

        return to_route('sales.show', $sale)->with('success', 'Return and refund recorded.');
    }
}
