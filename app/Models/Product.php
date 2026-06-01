<?php

namespace App\Models;

use App\Traits\HasFormattedTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory, HasFormattedTimestamps;

    /**
     * fillable
     *
     * Note: buy_price dan stock tidak lagi dimasukkan
     * - buy_price dihitung otomatis dari average pembelian
     * - stock diambil dari inventory.quantity
     *
     * @var array
     */
    protected $fillable = [
        'image', 'barcode', 'title', 'description', 'sell_price', 'category_id'
    ];

    /**
     * Attributes yang tidak boleh di-mass assign
     * Tambahkan 'stock' untuk mencegah error kolom tidak ditemukan
     */
    protected $guarded = ['id', 'stock'];

    /**
     * Appended attributes - virtual attributes
     */
    protected $appends = ['stock', 'average_buy_price'];

    // ==========================================
    // RELATIONSHIPS
    // ==========================================

    /**
     * category
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    // Purchase items for this product
    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class, 'product_id', 'id');
    }

    // Inventory for this product (ONE-TO-ONE - source of truth untuk stock)
    public function inventory()
    {
        return $this->hasOne(Inventory::class);
    }

    // Inventory adjustments for this product
    public function inventoryAdjustments()
    {
        return $this->hasMany(InventoryAdjustment::class);
    }

    // Stock movements for this product
    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    // Transaction details for this product (hasMany for aggregation)
    public function transactionDetails()
    {
        return $this->hasMany(TransactionDetail::class, 'product_id', 'id');
    }

    // Semua transaction melalui transaction_details
    public function transactions()
    {
        return $this->hasManyThrough(
            Transaction::class,          // Model akhir
            TransactionDetail::class,    // Pivot
            'product_id',                // FK di TransactionDetail menuju Product
            'id',                        // PK di Transaction
            'id',                        // PK di Product
            'transaction_id'             // FK di TransactionDetail menuju Transaction
        );
    }

    // ==========================================
    // ACCESSORS - CALCULATED FIELDS
    // ==========================================

    /**
     * Stock Attribute - VIRTUAL FIELD
     * Get stock from inventory.quantity (SINGLE SOURCE OF TRUTH)
     * Set stock will be ignored (must use InventoryService)
     *
     * @return Attribute
     */
    protected function stock(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->inventory?->quantity ?? 0,
            set: fn ($value) => null, // IGNORE - stock harus diupdate melalui InventoryService
        );
    }

    /**
     * Get average buy price from StockMovement ledger (purchase records)
     * Formula: Total purchase amount / Total purchase quantity
     *
     * @return Attribute
     */
    protected function averageBuyPrice(): Attribute
    {
        return Attribute::make(
            get: fn () => \App\Models\StockMovement::getAverageBuyPrice($this->id)
        );
    }

    /**
     * Override buy_price getter to return average buy price
     * This ensures backward compatibility
     *
     * @return Attribute
     */
    protected function buyPrice(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $this->average_buy_price ?: ($value ?? 0),
            set: fn ($value) => $value // Allow setting for initial import, but will be overridden by average
        );
    }

    /**
     * Alias for stock attribute (for backward compatibility)
     * Returns stock from inventory
     *
     * @return Attribute
     */
    protected function currentStock(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->stock
        );
    }

    /**
     * Check if product is in stock
     */
    public function isInStock(): bool
    {
        return $this->stock > 0;
    }

    /**
     * Check if product has enough stock for given quantity
     */
    public function hasEnoughStock(float $quantity): bool
    {
        return $this->stock >= $quantity;
    }

    /**
     * image
     *
     * @return Attribute
     */
    protected function image(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => asset('/storage/products/' . $value),
        );
    }

    // ==========================================
    // HELPER METHODS
    // ==========================================

    /**
     * Get stock dengan eager loading inventory
     * Lebih efisien untuk query collection
     */
    public function getStockWithInventory(): float
    {
        // Jika inventory sudah di-load, gunakan langsung
        if ($this->relationLoaded('inventory')) {
            return $this->inventory?->quantity ?? 0;
        }
        
        // Load inventory jika belum
        return $this->inventory()->first()?->quantity ?? 0;
    }

    /**
     * Scope untuk eager load inventory
     * Gunakan ini untuk efisiensi query
     */
    public function scopeWithStock($query)
    {
        return $query->with('inventory');
    }

    /**
     * Scope untuk filter produk yang stoknya rendah
     */
    public function scopeLowStock($query, $threshold = 10)
    {
        return $query->whereHas('inventory', function ($q) use ($threshold) {
            $q->where('quantity', '<=', $threshold)
              ->where('quantity', '>', 0);
        });
    }

    /**
     * Scope untuk filter produk yang habis
     */
    public function scopeOutOfStock($query)
    {
        return $query->whereHas('inventory', function ($q) {
            $q->where('quantity', '<=', 0);
        })->orWhereDoesntHave('inventory');
    }

    /**
     * Scope untuk filter produk yang ada stoknya
     */
    public function scopeInStock($query)
    {
        return $query->whereHas('inventory', function ($q) {
            $q->where('quantity', '>', 0);
        });
    }
}