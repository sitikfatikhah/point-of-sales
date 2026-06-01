<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use Illuminate\Support\Facades\DB;
use Exception;

/**
 * InventoryService
 *
 * Service untuk mengelola pergerakan stok.
 * Semua pergerakan stok (purchase, sale, adjustment) dicatat di StockMovement.
 * Stok aktual HANYA disimpan di Inventory.quantity (single source of truth).
 */
class InventoryService
{
    // ==========================================
    // PURCHASE PROCESSING
    // ==========================================

    /**
     * JURNAL PEMBELIAN (HIGH LEVEL)
     */
    public function processPurchase(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase) {
            foreach ($purchase->items as $item) {
                if (!$item->product_id) continue;

                $product = Product::find($item->product_id);
                
                // Get current stock from Inventory table
                $inventory = Inventory::getOrCreateForProduct($product);
                $currentStock = $inventory->quantity;
                $newStock = $currentStock + $item->quantity;

                // Create stock movement record
                StockMovement::create([
                    'product_id'       => $item->product_id,
                    'user_id'          => auth()->id(),
                    'movement_type'    => StockMovement::TYPE_PURCHASE,
                    'reference_type'   => 'purchase',
                    'reference_id'     => $purchase->id,
                    'quantity'         => $item->quantity,
                    'unit_price'       => $item->purchase_price,
                    'total_price'      => $item->total_price,
                    'quantity_before'  => $currentStock,
                    'quantity_after'   => $newStock,
                    'notes'            => "Purchase from {$purchase->supplier_name}",
                ]);

                // Update inventory quantity (ONLY source of truth)
                // $inventory->quantity = $newStock;
                // $inventory->save();

                //revisi untuk truth stock ada di inventory movement
                $this->syncProductInventory($product);
            }
        });
    }


    /**
     * REVERSE JURNAL PEMBELIAN (UNTUK UPDATE / DELETE)
     */
    public function reversePurchase(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase) {
            foreach ($purchase->items as $item) {
                if (!$item->product_id) continue;

                $product = Product::find($item->product_id);
                
                // Get current stock from Inventory table
                $inventory = Inventory::getOrCreateForProduct($product);
                $currentStock = $inventory->quantity;
                $newStock = max(0, $currentStock - $item->quantity);

                // Create reversal stock movement
                StockMovement::create([
                    'product_id'      => $item->product_id,
                    'user_id'         => auth()->id(),
                    'movement_type'   => StockMovement::TYPE_CORRECTION,
                    'reference_type'  => 'purchase',
                    'reference_id'    => $purchase->id,
                    'quantity'        => -$item->quantity,
                    'unit_price'      => $item->purchase_price,
                    'total_price'     => -$item->total_price,
                    'quantity_before' => $currentStock,
                    'quantity_after'  => $newStock,
                    'notes'           => "Reversed purchase from {$purchase->supplier_name}",
                ]);

                // Update inventory quantity (ONLY source of truth)
                // $inventory->quantity = $newStock;
                // $inventory->save();

                // revisi untuk truth stock ada di inventory movement
                $this->syncProductInventory($product);
            }
        });
    }


    // ==========================================
    // TRANSACTION/SALE PROCESSING
    // ==========================================

    /**
     * Validate stock before creating transaction
     * Returns array with 'valid' boolean and 'errors' array
     */
    public function validateStockForTransaction(array $cartItems): array
    {
        $errors = [];

        foreach ($cartItems as $item) {
            // Handle both object and array formats
            if (is_object($item)) {
                $productId = $item->product_id ?? null;
                $product = $item->product ?? ($productId ? Product::find($productId) : null);
                $requestedQty = $item->quantity;
            } else {
                $productId = $item['product_id'] ?? null;
                $product = $productId ? Product::find($productId) : null;
                $requestedQty = $item['quantity'] ?? 0;
            }

            if (!$product) continue;

            // Get current stock from Inventory table
            $inventory = Inventory::where('product_id', $product->id)->first();
            $currentStock = $inventory ? $inventory->quantity : 0;

            if ($currentStock <= 0) {
                $errors[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->title,
                    'message' => "Stok produk '{$product->title}' habis. Tidak dapat melakukan transaksi.",
                    'available' => $currentStock,
                    'requested' => $requestedQty,
                ];
            } elseif ($currentStock < $requestedQty) {
                $errors[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->title,
                    'message' => "Stok produk '{$product->title}' tidak mencukupi. Stok tersedia: {$currentStock}, diminta: {$requestedQty}",
                    'available' => $currentStock,
                    'requested' => $requestedQty,
                ];
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Validate stock and throw exception if insufficient
     * Use this when you want to halt execution on validation failure
     */
    public function validateStockOrFail(array $cartItems): void
    {
        $result = $this->validateStockForTransaction($cartItems);

        if (!$result['valid']) {
            throw new Exception($result['errors'][0]['message']);
        }
    }

    /**
     * Proses transaksi penjualan (OUT stok)
     */
    public function processTransaction($transaction): void
    {
        $transaction->load('details.product');

        DB::transaction(function () use ($transaction) {
            foreach ($transaction->details as $detail) {
                if (!$detail->product_id) continue;

                $product = Product::find($detail->product_id);
                
                // Get current stock from Inventory table
                $inventory = Inventory::getOrCreateForProduct($product);
                $currentStock = $inventory->quantity;
                $newStock = max(0, $currentStock - $detail->quantity);

                // Create stock movement record
                StockMovement::create([
                    'product_id'      => $detail->product_id,
                    'user_id'         => auth()->id(),
                    'movement_type'   => StockMovement::TYPE_SALE,
                    'reference_type'  => 'transaction',
                    'reference_id'    => $transaction->id,
                    'quantity'        => -$detail->quantity,
                    'unit_price'      => $detail->price / $detail->quantity,
                    'total_price'     => $detail->price,
                    'quantity_before' => $currentStock,
                    'quantity_after'  => $newStock,
                    'notes'           => "Sale invoice {$transaction->invoice}",
                ]);

                // Update inventory quantity (ONLY source of truth)
                // $inventory->quantity = $newStock;
                // $inventory->save();

                // revisi untuk truth stock ada di inventory movement
                $this->syncProductInventory($product);
            }
        });
    }


    /**
     * Reverse transaction (return stock)
     */
    public function reverseTransaction($transaction): void
    {
        $transaction->load('details.product');

        DB::transaction(function () use ($transaction) {
            foreach ($transaction->details as $detail) {
                if (!$detail->product_id) {
                    continue;
                }

                $product = $detail->product;
                
                // Get current stock from Inventory table
                $inventory = Inventory::getOrCreateForProduct($product);
                $currentStock = $inventory->quantity;
                $newStock = $currentStock + $detail->quantity;

                // Create return movement
                StockMovement::create([
                    'product_id' => $detail->product_id,
                    'user_id' => auth()->id(),
                    'movement_type' => StockMovement::TYPE_RETURN,
                    'reference_type' => 'transaction',
                    'reference_id' => $transaction->id,
                    'quantity' => $detail->quantity, // Positive for incoming
                    'unit_price' => $detail->price / $detail->quantity,
                    'total_price' => $detail->price,
                    'quantity_before' => $currentStock,
                    'quantity_after' => $newStock,
                    'notes' => "Return for invoice: {$transaction->invoice}",
                ]);

                // Update inventory quantity (ONLY source of truth)
                // $inventory->quantity = $newStock;
                // $inventory->save();

                // revisi untuk truth stock ada di inventory movement
                $this->syncProductInventory($product);
            }
        });
    }

    // ==========================================
    // MANUAL ADJUSTMENT PROCESSING
    // ==========================================

    /**
     * Create manual stock adjustment with journal number
     * This creates both InventoryAdjustment and StockMovement records
     */
    public function createAdjustment(
        Product $product,
        float $quantity,
        string $type,
        ?string $reason = null,
        ?string $notes = null,
        ?int $userId = null
    ): array {
        return DB::transaction(function () use ($product, $quantity, $type, $reason, $notes, $userId) {
            // Get current stock from Inventory table
            $inventory = Inventory::getOrCreateForProduct($product);
            $currentStock = $inventory->quantity;
            $journalNumber = InventoryAdjustment::generateJournalNumber();

            // Determine movement type and quantity sign
            $isIncoming = in_array($type, InventoryAdjustment::getIncomingTypes());
            $movementType = $isIncoming ? StockMovement::TYPE_ADJUSTMENT_IN : StockMovement::TYPE_ADJUSTMENT_OUT;
            $quantityChange = $isIncoming ? abs($quantity) : -abs($quantity);
            $newStock = $isIncoming ? $currentStock + abs($quantity) : max(0, $currentStock - abs($quantity));

            // Create inventory adjustment record (for journal)
            $adjustment = InventoryAdjustment::create([
                'journal_number' => $journalNumber,
                'product_id' => $product->id,
                'user_id' => $userId ?? auth()->id(),
                'type' => $type,
                'quantity_change' => $quantityChange,
                'reason' => $reason,
                'notes' => $notes,
            ]);

            // Create stock movement record (for ledger)
            $stockMovement = StockMovement::create([
                'product_id' => $product->id,
                'user_id' => $userId ?? auth()->id(),
                'movement_type' => $movementType,
                'reference_type' => 'adjustment',
                'reference_id' => $adjustment->id,
                'quantity' => $quantityChange,
                'unit_price' => 0, // No price for adjustment
                'total_price' => 0,
                'quantity_before' => $currentStock,
                'quantity_after' => $newStock,
                'journal_number' => $journalNumber,
                'notes' => $reason ?? $notes,
            ]);

            // Update inventory quantity (ONLY source of truth)
            $inventory->quantity = $newStock;
            $inventory->save();

            return [
                'adjustment' => $adjustment,
                'movement' => $stockMovement,
            ];
        });
    }

    /**
     * Stock correction (set to specific quantity)
     */
    public function stockCorrection(
        Product $product,
        float $newQuantity,
        ?string $reason = null,
        ?int $userId = null
    ): array {
        // Get current stock from Inventory table
        $inventory = Inventory::getOrCreateForProduct($product);
        $currentStock = $inventory->quantity;
        $difference = $newQuantity - $currentStock;

        // Tentukan tipe berdasarkan apakah menambah atau mengurangi
        $type = $difference >= 0
            ? InventoryAdjustment::TYPE_ADJUSTMENT_IN  // Stok naik
            : InventoryAdjustment::TYPE_ADJUSTMENT_OUT; // Stok turun

        return $this->createAdjustment(
            $product,
            abs($difference),
            $type,
            $reason ?? "Stock correction: set from {$currentStock} to {$newQuantity}",
            null,
            $userId
        );
    }

    // ==========================================
    // STOCK QUERIES
    // ==========================================

    /**
     * Get current stock for a product from Inventory table
     */
    public function getCurrentStock(Product $product): float
    {
        $inventory = Inventory::where('product_id', $product->id)->first();
        return $inventory ? $inventory->quantity : 0;
    }

    /**
     * Ringkasan inventory (DASHBOARD)
     */
    public function getStockHistory(Product $product, ?string $from = null, ?string $to = null)
    {
        $query = StockMovement::forProduct($product->id)
            ->with('user')
            ->orderBy('created_at', 'desc');

        if ($from && $to) {
            $query->dateRange($from, $to);
        }

        return $query->get();
    }

    /**
     * Get inventory summary
     */
    public function getInventorySummary(): array
    {
        $totalStockValue = 0;
        $totalSellValue = 0;

        Product::chunk(100, function ($products) use (&$totalStockValue, &$totalSellValue) {
            foreach ($products as $product) {
                // Get stock from Inventory table
                $inventory = Inventory::where('product_id', $product->id)->first();
                $stock = $inventory ? $inventory->quantity : 0;
                
                $buyPrice = StockMovement::getAverageBuyPrice($product->id);
                $totalStockValue += $stock * $buyPrice;
                $totalSellValue += $stock * $product->sell_price;
            }
        });

        return [
            'total_products' => Product::count(),
            'total_stock_value' => $totalStockValue,
            'total_sell_value' => $totalSellValue,
            'low_stock_count' => Inventory::where('quantity', '<=', 10)->where('quantity', '>', 0)->count(),
            'out_of_stock_count' => Inventory::where('quantity', '<=', 0)->count(),
        ];
    }

    /**
     * Sync inventory with stock movements
     * Recalculates inventory.quantity from all stock movements
     */
    public function syncInventoryFromMovements(): int
    {
        $synced = 0;

        Product::chunk(100, function ($products) use (&$synced) {
            foreach ($products as $product) {
                // Calculate stock from movements
                $calculatedStock = StockMovement::getCurrentStock($product->id);

                // Update or create inventory record
                $inventory = Inventory::firstOrNew(['product_id' => $product->id]);
                $inventory->barcode = $product->barcode;
                $inventory->quantity = $calculatedStock;
                $inventory->save();

                $synced++;
            }
        });

        return $synced;
    }

    /**
     * Legacy method for backward compatibility
     */
    public function syncInventoryWithProducts(): int
    {
        return $this->syncInventoryFromMovements();
    }

    private function syncProductInventory(Product $product): void
    {
        $inventory = Inventory::firstOrNew([
            'product_id' => $product->id,
        ]);

        $inventory->barcode = $product->barcode;

        $inventory->quantity = StockMovement::where(
            'product_id',
            $product->id
        )->sum('quantity');

        $inventory->save();
    }
}