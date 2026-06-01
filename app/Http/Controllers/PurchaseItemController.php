<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Http\Request;

class PurchaseItemController extends Controller
{
    /**
     * List purchase items (optional, mostly for debug / admin).
     */
    public function index()
    {
        return response()->json(
            PurchaseItem::with(['purchase', 'product'])
                ->latest()
                ->paginate(10)
        );
    }

    /**
     * Store a newly created purchase item.
     * NOTE:
     * Normal flow: item dibuat via PurchaseController (transactional).
     * Method ini hanya untuk API/manual insert.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'purchase_id'       => 'required|exists:purchases,id',
            'product_id'        => 'required|exists:products,id',
            'barcode'           => 'required|string',
            'quantity'          => 'required|numeric|min:1', // FIX: tidak boleh 0
            'purchase_price'    => 'required|numeric|min:0',
            'total_price'       => 'required|numeric|min:0',
            'tax_percent'       => 'nullable|numeric|min:0',
            'discount_percent'  => 'nullable|numeric|min:0',
            'warehouse'         => 'nullable|string|max:255',
            'batch'             => 'nullable|string|max:255',
            'expired'           => 'nullable|date',
            'currency'          => 'nullable|string|size:3',
        ]);

        $validated['currency'] ??= 'IDR';

        $item = PurchaseItem::create($validated);

        return response()->json([
            'message' => 'Purchase item created successfully.',
            'item'    => $item->load(['product', 'purchase']),
        ], 201);
    }

    /**
     * Display the specified purchase item.
     */
    public function show(PurchaseItem $purchaseItem)
    {
        return response()->json(
            $purchaseItem->load(['purchase', 'product'])
        );
    }

    /**
     * Update the specified purchase item.
     */
    public function update(Request $request, PurchaseItem $purchaseItem)
    {
        $validated = $request->validate([
            'product_id'        => 'required|exists:products,id',
            'barcode'           => 'required|string',
            'quantity'          => 'required|numeric|min:1',
            'purchase_price'    => 'required|numeric|min:0',
            'total_price'       => 'required|numeric|min:0',
            'tax_percent'       => 'nullable|numeric|min:0',
            'discount_percent'  => 'nullable|numeric|min:0',
            'warehouse'         => 'nullable|string|max:255',
            'batch'             => 'nullable|string|max:255',
            'expired'           => 'nullable|date',
            'currency'          => 'nullable|string|size:3',
        ]);

        $purchaseItem->update($validated);

        return response()->json([
            'message' => 'Purchase item updated successfully.',
            'item'    => $purchaseItem->load(['product', 'purchase']),
        ]);
    }

    /**
     * Remove the specified purchase item.
     */
    public function destroy(PurchaseItem $purchaseItem)
    {
        $purchaseItem->delete();

        return response()->json([
            'message' => 'Purchase item deleted successfully.',
        ]);
    }

    /**
     * HARD BLOCK:
     * Prevent accidental usage as page controller.
     */
    public function __call($method, $parameters)
    {
        abort(404);
    }
}