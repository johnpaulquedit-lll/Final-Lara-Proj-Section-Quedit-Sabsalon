<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\SaleItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'product_id',
    'sale_id',
    'quantity',
    'unit_price',
    'line_discount',
])]
class SaleItem extends Model
{
    /** @use HasFactory<SaleItemFactory> */
    use HasFactory;

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class)->withTrashed();
    }

    /** @return HasMany<SaleReturn, $this> */
    public function saleReturns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function lineTotal(): BigDecimal
    {
        return BigDecimal::of($this->unit_price)->multipliedBy($this->quantity)->minus($this->line_discount);
    }

    public function remainingQuantity(): int
    {
        return $this->quantity - $this->saleReturns->sum('quantity');
    }

    public function refundFor(int $quantity): BigDecimal
    {
        $returned = $this->saleReturns->sum('quantity') + $quantity;
        $refund = $this->lineTotal()->multipliedBy($returned)->dividedBy($this->quantity, 2, RoundingMode::HalfUp);

        foreach ($this->saleReturns as $previous) {
            $refund = $refund->minus($previous->refund_amount);
        }

        return $refund;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'line_discount' => 'decimal:2',
        ];
    }
}
