<?php

namespace App\Models;

use App\Traits\HasFormattedTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB; //baru untuk transaksi database

/**
 * StockMovement Model
 *
 * Ledger utama untuk pencatatan semua pergerakan stok:
 * - Purchase: Barang masuk dari pembelian
 * - Sale: Barang keluar dari penjualan
 * - Adjustment In/Out: Koreksi stok manual dengan nomor jurnal
 * - Return: Barang kembali
 * - Damage: Barang rusak
 * - Correction: Koreksi sistem
 */
class StockMovement extends Model
{
    use HasFactory, HasFormattedTimestamps;

    protected $table = 'stock_movements';

    protected $fillable = [
        'product_id',
        'user_id',
        'movement_type',
        'reference_type',
        'reference_id',
        'quantity',
        'unit_price',
        'total_price',
        'quantity_before',
        'quantity_after',
        'journal_number',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'total_price' => 'decimal:2',
        'quantity_before' => 'decimal:2',
        'quantity_after' => 'decimal:2',
    ];

    // Movement Type Constants
    const TYPE_PURCHASE = 'purchase';
    const TYPE_SALE = 'sale';
    const TYPE_ADJUSTMENT_IN = 'adjustment_in';
    const TYPE_ADJUSTMENT_OUT = 'adjustment_out';
    const TYPE_RETURN = 'return';
    const TYPE_DAMAGE = 'damage';
    const TYPE_CORRECTION = 'correction';

    const TYPE_REVERSAL = 'reversal';

    /**
     * Get all available movement types
     */
    public static function getTypes(): array
    {
        return [
            self::TYPE_PURCHASE,
            self::TYPE_SALE,
            self::TYPE_ADJUSTMENT_IN,
            self::TYPE_ADJUSTMENT_OUT,
            self::TYPE_RETURN,
            self::TYPE_DAMAGE,
            self::TYPE_CORRECTION,
            self::TYPE_REVERSAL,
        ];
    }

    /**
     * Get types that increase stock
     */
    public static function getIncomingTypes(): array
    {
        return [
            self::TYPE_PURCHASE,
            self::TYPE_ADJUSTMENT_IN,
            self::TYPE_RETURN,
        ];
    }

    /**
     * Get types that decrease stock
     */
    public static function getOutgoingTypes(): array
    {
        return [
            self::TYPE_SALE,
            self::TYPE_ADJUSTMENT_OUT,
            self::TYPE_DAMAGE,
            self::TYPE_REVERSAL,
        ];
    }

    public static function replaceWithReversal(array $data): void
    {
        DB::transaction(function () use ($data) {

            // 1. Ambil movement lama berdasarkan reference
            $oldMovements = self::where('reference_type', 'purchase')
                ->where('reference_id', $data['reference_id'])
                ->get();

            foreach ($oldMovements as $old) {

                // 2. Buat reversal entry (negatif dari data lama)
                self::create([
                    'product_id'      => $old->product_id,
                    'user_id'         => auth()->id(),
                    'movement_type'   => self::TYPE_REVERSAL,
                    'reference_type'  => 'purchase',
                    'reference_id'    => $old->reference_id,
                    'quantity'        => -abs($old->quantity),
                    'unit_price'      => $old->unit_price,
                    'total_price'     => -abs($old->total_price),
                    'quantity_before' => $old->quantity_after,
                    'quantity_after'  => $old->quantity_before,
                    'journal_number'  => self::generateJournalNumber(),
                    'notes'           => 'Reversal dari edit purchase #' . $old->reference_id,
                ]);
            }

            // 3. Hitung stok terakhir
            $currentStock = self::forProduct($data['product_id'])
                ->orderByDesc('id')
                ->first();

            $quantityBefore = $currentStock;
            $quantityAfter  = $currentStock + $data['quantity'];

            // 4. Insert purchase baru (hasil edit)
            self::create([
                'product_id'      => $data['product_id'],
                'user_id'         => auth()->id(),
                'movement_type'   => self::TYPE_PURCHASE,
                'reference_type'  => 'purchase',
                'reference_id'    => $data['reference_id'],
                'quantity'        => $data['quantity'],
                'unit_price'      => $data['unit_price'],
                'total_price'     => $data['quantity'] * $data['unit_price'],
                'quantity_before' => $quantityBefore,
                'quantity_after'  => $quantityAfter,
                'journal_number'  => self::generateJournalNumber(),
                'notes'           => 'Purchase hasil edit',
            ]);
        });
    }

    // ==========================================
    // RELATIONSHIPS
    // ==========================================

    /**
     * Relasi ke Product
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Relasi ke User (yang melakukan movement)
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the related reference model (Purchase, Transaction, InventoryAdjustment)
     */
    public function getReference()
    {
        if (!$this->reference_type || !$this->reference_id) {
            return null;
        }

        $modelClass = match ($this->reference_type) {
            'purchase' => Purchase::class,
            'transaction' => Transaction::class,
            'adjustment' => InventoryAdjustment::class,
            default => null,
        };

        if ($modelClass) {
            return $modelClass::find($this->reference_id);
        }

        return null;
    }

    // ==========================================
    // SCOPES
    // ==========================================

    /**
     * Scope for filtering by movement type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('movement_type', $type);
    }

    /**
     * Scope for filtering incoming movements (stock in)
     */
    public function scopeIncoming($query)
    {
        return $query->whereIn('movement_type', self::getIncomingTypes());
    }

    /**
     * Scope for filtering outgoing movements (stock out)
     */
    public function scopeOutgoing($query)
    {
        return $query->whereIn('movement_type', self::getOutgoingTypes());
    }

    /**
     * Scope for filtering by product
     */
    public function scopeForProduct($query, int $productId)
    {
        return $query->where('product_id', $productId);
    }

    /**
     * Scope for filtering by reference
     */
    public function scopeForReference($query, string $referenceType, int $referenceId)
    {
        return $query->where('reference_type', $referenceType)
                     ->where('reference_id', $referenceId);
    }

    /**
     * Scope for filtering by date range
     */
    public function scopeDateRange($query, $from, $to)
    {
        return $query->whereBetween('created_at', [$from, $to]);
    }

    /**
     * Scope for filtering by journal number
     */
    public function scopeWithJournal($query)
    {
        return $query->whereNotNull('journal_number');
    }

    /**
     * Scope for purchase movements only
     */
    public function scopePurchases($query)
    {
        return $query->where('movement_type', self::TYPE_PURCHASE);
    }

    /**
     * Scope for sale movements only
     */
    public function scopeSales($query)
    {
        return $query->where('movement_type', self::TYPE_SALE);
    }

    // ==========================================
    // STATIC METHODS
    // ==========================================

    /**
     * Get current stock for a product from stock movements
     */
    public static function getCurrentStock(int $productId): float
    {
        return self::where('product_id', $productId)
            ->sum('quantity');
    }

    /**
     * Calculate average buy price for a product
     * Formula: Total purchase amount / Total purchase quantity
     */
    public static function getAverageBuyPrice(int $productId): float
    {
        $purchaseData = self::forProduct($productId)
            ->purchases()
            ->selectRaw('SUM(total_price) as total_amount, SUM(quantity) as total_quantity')
            ->first();

        if (!$purchaseData || $purchaseData->total_quantity == 0) {
            return 0;
        }

        return round($purchaseData->total_amount / $purchaseData->total_quantity, 2);
    }

    /**
     * Generate journal number for manual adjustments
     */
    public static function generateJournalNumber(): string
    {
        $prefix = 'ADJ';
        $date = now()->format('Ymd');
        $lastJournal = self::withJournal()
            ->whereDate('created_at', now())
            ->orderBy('id', 'desc')
            ->first();

        if ($lastJournal && preg_match('/ADJ' . $date . '(\d{4})/', $lastJournal->journal_number, $matches)) {
            $sequence = str_pad((int)$matches[1] + 1, 4, '0', STR_PAD_LEFT);
        } else {
            $sequence = '0001';
        }

        return "{$prefix}{$date}{$sequence}";
    }

    // ==========================================
    // ACCESSORS
    // ==========================================

    /**
     * Check if this is an incoming movement
     */
    public function isIncoming(): bool
    {
        return in_array($this->movement_type, self::getIncomingTypes());
    }

    /**
     * Check if this is an outgoing movement
     */
    public function isOutgoing(): bool
    {
        return in_array($this->movement_type, self::getOutgoingTypes());
    }

    /**
     * Get movement type label
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->movement_type) {
            self::TYPE_PURCHASE => 'Pembelian',
            self::TYPE_SALE => 'Penjualan',
            self::TYPE_ADJUSTMENT_IN => 'Adjustment Masuk',
            self::TYPE_ADJUSTMENT_OUT => 'Adjustment Keluar',
            self::TYPE_RETURN => 'Return',
            self::TYPE_DAMAGE => 'Barang Rusak',
            self::TYPE_CORRECTION => 'Koreksi',
            default => $this->movement_type,
        };
    }

    //baru untuk booted
    protected static function booted(): void
    {
        static::created(function (StockMovement $movement) {

            $inventory = Inventory::firstOrCreate(
                ['product_id' => $movement->product_id],
                [
                    'barcode' => $movement->product?->barcode,
                    'quantity' => 0,
                ]
            );

            $inventory->syncQuantityFromMovements();
        });

        static::updated(function (StockMovement $movement) {

            $inventory = Inventory::where(
                'product_id',
                $movement->product_id
            )->first();

            if ($inventory) {
                $inventory->syncQuantityFromMovements();
            }
        });

        static::deleted(function (StockMovement $movement) {

            $inventory = Inventory::where(
                'product_id',
                $movement->product_id
            )->first();

            if ($inventory) {
                $inventory->syncQuantityFromMovements();
            }
        });
    }
}
