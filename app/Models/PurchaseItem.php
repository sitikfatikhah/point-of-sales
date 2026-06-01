<?php

namespace App\Models;

use App\Traits\HasFormattedTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PurchaseItem extends Model
{
    protected $fillable = [
        'purchase_id',
        'product_id',
        'barcode',
        'quantity',
        'purchase_price',
        'total_price',
        'tax_percent',
        'discount_percent',
        'warehouse',
        'batch',
        'expired',
        'currency',
    ];

    protected $casts = [
        'quantity' => 'float',
        'purchase_price' => 'float',
        'total_price' => 'float',
        'tax_percent' => 'float',
        'discount_percent' => 'float',
        'expired' => 'date',
    ];

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}

