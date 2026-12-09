<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Category;
use App\Models\PurchaseItem;
use App\Models\TransactionDetail;
use Inertia\Inertia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        // 1. Ambil Filters
        $filters = [
            'search' => $request->input('search'),
            'category_id' => $request->input('category_id'),
            'stock_status' => $request->input('stock_status'),
        ];

        // 2. Query Utama: Menggunakan Average Price
        $productsQuery = Product::query()
            ->with(['category'])
            ->leftJoin('inventories', 'products.id', '=', 'inventories.product_id')
            ->leftJoin('purchase_items', 'products.id', '=', 'purchase_items.product_id')
            ->select(
                'products.id',
                'products.title',
                'products.barcode',
                'products.category_id',
                'products.sell_price',
                'inventories.quantity as current_stock',
                // Menghitung rata-rata harga beli (Weighted Average)
                DB::raw('IFNULL(AVG(purchase_items.purchase_price), 0) as last_buy_price') 
            )
            ->groupBy(
                'products.id', 
                'products.title', 
                'products.barcode', 
                'products.category_id', 
                'products.sell_price', 
                'inventories.quantity'
            )
            ->orderBy('products.title');

        // 3. Apply Filters
        if ($filters['search']) {
            $search = $filters['search'];
            $productsQuery->where(function ($q) use ($search) {
                $q->where('products.title', 'like', "%{$search}%")
                  ->orWhere('products.barcode', 'like', "%{$search}%");
            });
        }

        if ($filters['category_id']) {
            $productsQuery->where('products.category_id', $filters['category_id']);
        }

        if ($filters['stock_status']) {
            match ($filters['stock_status']) {
                'low' => $productsQuery->where('inventories.quantity', '>', 0)
                                     ->where('inventories.quantity', '<=', 10),
                'out' => $productsQuery->where('inventories.quantity', '<=', 0),
                'available' => $productsQuery->where('inventories.quantity', '>', 10),
                default => null
            };
        }

        $products = $productsQuery->paginate(15)->withQueryString();

        // 4. Kalkulasi Summary
        $summary = [
            'total_products' => Product::count(),
            'total_stock' => DB::table('inventories')->sum('quantity') ?? 0,
            'total_stock_value' => DB::table('inventories')
                ->join('purchase_items', 'inventories.product_id', '=', 'purchase_items.product_id')
                ->selectRaw('SUM(inventories.quantity * (SELECT AVG(purchase_price) FROM purchase_items WHERE product_id = inventories.product_id)) as total')
                ->value('total') ?? 0,
            'low_stock_count' => DB::table('inventories')->where('quantity', '>', 0)->where('quantity', '<=', 10)->count(),
            'out_of_stock_count' => DB::table('inventories')->where('quantity', '<=', 0)->count(),
            'today_movements' => \App\Models\StockMovement::whereDate('created_at', today())->count(),
        ];

        $categories = \App\Models\Category::orderBy('name')->get(['id', 'name']);
        $recentMovements = \App\Models\StockMovement::with(['product:id,title,barcode', 'user:id,name'])->latest()->take(5)->get();

        return \Inertia\Inertia::render('Dashboard/Reports/Inventories', [
            'products' => $products,
            'filters' => $filters,
            'summary' => $summary,
            'categories' => $categories,
            'recentAdjustments' => $recentMovements->map(fn($m) => [
                'id' => $m->id,
                'product' => $m->product,
                'user' => $m->user,
                'type' => $m->movement_type,
                'quantity_change' => $m->quantity,
                'created_at' => $m->created_at,
            ]),
        ]);
    }
        public function show($id)
        {
            try {
                $product = Product::with([
                    'category',
                    'stockMovements' => fn($q) => $q->with('user:id,name')->latest()->take(10),
                ])
                ->withSum('purchaseItems as total_purchased', 'quantity')
                ->withSum('transactionDetails as total_sold', 'quantity')
                ->select('products.*')
                /** * Perhitungan Harga Beli Rata-rata:
                 * Mengambil SUM dari total_price dibagi SUM dari quantity 
                 * sesuai data di tabel purchase_items
                 */
                ->selectRaw("
                    (
                        SELECT IFNULL(SUM(total_price) / NULLIF(SUM(quantity),0),0)
                        FROM purchase_items
                        WHERE product_id = products.id
                    ) as last_buy_price
                ")
                // ->selectRaw('
                //     (SELECT IFNULL(quantity, 0) 
                //      FROM inventories 
                //      WHERE product_id = products.id LIMIT 1) as current_inventory_stock
                // ')
                ->findOrFail($id);

                // TOTAL REAL PEMBELIAN
                $product->total_purchased = PurchaseItem::where('product_id', $id)
                    ->sum('quantity');

                // TOTAL REAL PENJUALAN
                $product->total_sold = TransactionDetail::where('product_id', $id)
                    ->sum('quantity');
                
                $product->current_stock = StockMovement::getCurrentStock($id);

                $movementSummary = [
                    'total_in' => (float) StockMovement::where('product_id', $id)
                        ->where('quantity', '>', 0)
                        ->sum('quantity'),

                    'total_out' => (float) abs(
                        StockMovement::where('product_id', $id)
                            ->where('quantity', '<', 0)
                            ->sum('quantity')
                    ),

                    'current_stock' => (float) StockMovement::getCurrentStock($id),
                ];

                return response()->json([
                    'product' => $product,
                    'movementSummary' => $movementSummary,
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'error' => 'Server Error',
                    'message' => $e->getMessage()
                ], 500);
            }
        }


    // public function create() {}
    // public function store(Request $request) {}
    // public function edit($id) {}
    // public function update(Request $request, $id) {}
    // public function destroy($id) {}
}
