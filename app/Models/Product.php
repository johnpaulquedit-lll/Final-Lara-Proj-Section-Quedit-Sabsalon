<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'brand_id',
    'category_id',
    'unit_id',
    'sku',
    'name',
    'model',
    'selling_price',
    'reorder_level',
    'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<ReceiptItem, $this> */
    public function receiptItems(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }

    /** @return HasMany<StockAdjustment, $this> */
    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    /** @return HasMany<SaleItem, $this> */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function stockOnHand(): int
    {
        $received = $this->receiptItems()
            ->whereRelation('goodsReceipt', 'status', GoodsReceipt::POSTED)
            ->sum('quantity');

        $completedSales = Sale::query()->where('status', Sale::COMPLETED)->select('id');
        $soldItems = $this->saleItems()->whereIn('sale_id', $completedSales);
        $sold = $soldItems->sum('quantity');
        $restocked = SaleReturn::query()->whereIn('sale_item_id', $soldItems->select('id'))->sum('restock_qty');

        return $received - $sold + $restocked + $this->stockAdjustments()->sum('qty_change');
    }

    public function isLowStock(): bool
    {
        return $this->stockOnHand() <= $this->reorder_level;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'reorder_level' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
