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
        'thumbnail_path',
        'medium_path',
        'alt_text',
        'color',
        'is_primary',
        'sort_order',
        'width',
        'height',
        'file_size',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'sort_order' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'file_size' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getUrlAttribute(): ?string
    {
        return $this->resolveUrl($this->image_path);
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->resolveUrl(
            $this->thumbnail_path ?? $this->image_path
        );
    }

    public function getMediumUrlAttribute(): ?string
    {
        return $this->resolveUrl(
            $this->medium_path ?? $this->image_path
        );
    }

    public function getLargeUrlAttribute(): ?string
    {
        return $this->resolveUrl($this->image_path);
    }

    private function resolveUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        if (
            str_starts_with($path, 'https://') ||
            str_starts_with($path, 'http://')
        ) {
            return $path;
        }

        if (str_starts_with($path, 'images/')) {
            return asset($path);
        }

        return Storage::disk('public')->url($path);
    }
}