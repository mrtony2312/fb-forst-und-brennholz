<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    protected $guarded = [];

    protected $casts = ['is_primary' => 'boolean'];

    public static function mediaRelativePath(string $path): string
    {
        $rel = ltrim((string) (preg_replace('#^assets/images/#', '', $path) ?? $path), '/');

        if ($rel === '' || preg_match('/\.(jpe?g|png|webp|gif)$/i', $rel) === 1) {
            return $rel;
        }

        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            if (is_file(public_path('media/'.$rel.'.'.$extension))) {
                return $rel.'.'.$extension;
            }
        }

        return $rel;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Public web URL for the stored asset file (root-relative so local hosts always match). */
    public function getUrlAttribute(): string
    {
        // stored as "assets/images/<cat>/<slug>/01.jpg" -> served from public/media/...
        return '/media/'.ltrim(self::mediaRelativePath((string) $this->path), '/');
    }
}
