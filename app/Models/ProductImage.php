<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;

class ProductImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'image_path',
        'alt_text',
        'color',
        'is_primary',
        'sort_order',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getUrlAttribute()
    {
        $path = $this->image_path;

        // External image URLs
        if (
            str_starts_with($path, 'https://') ||
            str_starts_with($path, 'http://')
        ) {
            return $path;
        }

        // Images inside the public directory
        if (str_starts_with($path, 'images/')) {
            return asset($path);
        }

        // Images uploaded through the admin dashboard
        return Storage::disk('public')->url($path);
    }
}