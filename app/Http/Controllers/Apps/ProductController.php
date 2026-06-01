<?php

namespace App\Http\Controllers\Apps;

use Inertia\Inertia;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only([
            'search',
            'barcode',
            'category',
            'date_from',
            'date_to',
            'per_page',
        ]);

        $perPage = (int) ($filters['per_page'] ?? 10);

            if (!in_array($perPage, [5, 10, 25, 50, 100], true)) {
                $perPage = 10;
            }

        $products = Product::query()
            ->with('category')
            ->when($filters['search'] ?? null, function ($q, $search) {

                $search = trim($search);

                $q->where(function ($query) use ($search) {

                    if (ctype_digit($search) && strlen($search) >= 6) {
                        $query->orWhere('barcode', $search);
                    }

                    $query->orWhere('barcode', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%") // ✅ FIX CONSISTENT
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('category', function ($q) use ($search) {
                            $q->where('name', 'like', "%{$search}%");
                        });
                });
            })

            ->when($filters['category'] ?? null, function ($q, $category) {
                if (is_numeric($category)) {
                    $q->where('category_id', $category);
                }
            })

            ->when($filters['date_from'] ?? null, fn ($q, $date) =>
                $q->whereDate('created_at', '>=', $date)
            )

            ->when($filters['date_to'] ?? null, fn ($q, $date) =>
                $q->whereDate('created_at', '<=', $date)
            )

            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('Dashboard/Products/Index', [
            'products' => $products,
            'filters' => array_merge($filters, [
                'per_page' => (string) $perPage,
            ]),
        ]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/Products/Create', [
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'barcode' => 'required|unique:products,barcode',
            'title' => 'required',
            'description' => 'required',
            'category_id' => 'required|numeric',
            'sell_price' => 'required',
            'image' => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $image->storeAs('public/products', $image->hashName());
            $data['image'] = $image->hashName();
        }

        Product::create($data);

        return to_route('products.index');
    }

    public function edit(Product $product)
    {
        return Inertia::render('Dashboard/Products/Edit', [
            'product' => $product,
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate([
            'barcode' => 'required|unique:products,barcode,' . $product->id,
            'title' => 'required',
            'description' => 'required',
            'category_id' => 'required|numeric',
            'sell_price' => 'required',
            'image' => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        if ($request->hasFile('image')) {

            if ($product->image) {
                Storage::disk('local')->delete('public/products/' . $product->image);
            }

            $image = $request->file('image');
            $image->storeAs('public/products', $image->hashName());
            $data['image'] = $image->hashName();
        }

        $product->update($data);

        return to_route('products.index');
    }

    public function destroy(Product $product)
    {
        if ($product->image) {
            Storage::disk('local')->delete('public/products/' . $product->image);
        }

        $product->delete();

        return back();
    }
}