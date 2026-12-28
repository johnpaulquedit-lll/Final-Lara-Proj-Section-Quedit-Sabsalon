<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Database\Factories\GoodsReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'supplier_id',
    'supplier_ref',
    'status',
    'received_at',
    'posted_at',
])]
class GoodsReceipt extends Model
{
    /** @use HasFactory<GoodsReceiptFactory> */
    use HasFactory;

    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<ReceiptItem, $this> */
    public function receiptItems(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }

    public function totalCost(): string
    {
        $total = BigDecimal::of('0.00');

        foreach ($this->receiptItems as $item) {
            $total = $total->plus(BigDecimal::of($item->unit_cost)->multipliedBy($item->quantity));
        }

        return (string) $total;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }
}
