<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    protected $guarded = [];

    protected $casts = ['is_primary' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Public web URL for the stored asset file (root-relative so local hosts always match). */
    public function getUrlAttribute(): string
    {
        // stored as "assets/images/<cat>/<slug>/01.jpg" -> served from public/media/...
        $rel = preg_replace('#^assets/images/#', '', (string) $this->path);
        $url = '/media/'.ltrim((string) $rel, '/');

        // Cache-bust query for Merchant re-crawls when the file changes on disk.
        $abs = public_path('media/'.ltrim((string) $rel, '/'));
        if (is_file($abs)) {
            $url .= '?v='.filemtime($abs);
        }

        return $url;
    }
}
