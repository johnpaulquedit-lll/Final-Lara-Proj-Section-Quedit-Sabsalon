<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'customer_id',
    'user_id',
    'sale_number',
    'status',
    'fulfillment',
    'delivery_address',
    'sale_date',
    'completed_at',
])]
class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory, SoftDeletes;

    public const STORE_TIMEZONE = 'Asia/Manila';

    public const DRAFT = 'draft';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const PICKUP = 'pickup';

    public const DELIVERY = 'delivery';

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SaleItem, $this> */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function total(): string
    {
        $total = BigDecimal::of('0.00');

        foreach ($this->saleItems as $item) {
            $total = $total->plus($item->lineTotal());
        }

        return (string) $total;
    }

    public function refunded(): string
    {
        $total = BigDecimal::of('0.00');

        foreach ($this->saleItems->flatMap->saleReturns as $return) {
            $total = $total->plus($return->refund_amount);
        }

        return (string) $total;
    }

    public function netTotal(): string
    {
        return (string) BigDecimal::of($this->total())->minus($this->refunded());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sale_date' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
