<?php

namespace Tests\Unit\Merchant;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FixMerchantImagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_adds_extension_and_updates_image_path(): void
    {
        $dir = public_path('media/_test_fix');
        File::ensureDirectoryExists($dir);

        $src = $dir.'/stove-no-ext';
        $img = imagecreatetruecolor(120, 100);
        $bg = imagecolorallocate($img, 240, 240, 240);
        imagefilledrectangle($img, 0, 0, 120, 100, $bg);
        imagejpeg($img, $src, 90);
        imagedestroy($img);

        $product = Product::factory()->create([
            'price' => 10,
            'in_stock' => true,
        ]);

        $image = ProductImage::create([
            'product_id' => $product->id,
            'path' => 'assets/images/_test_fix/stove-no-ext',
            'alt' => 'test',
            'position' => 0,
            'is_primary' => true,
        ]);

        try {
            Artisan::call('merchant:fix-images', ['--min-side' => 200]);

            $image->refresh();
            $this->assertSame('assets/images/_test_fix/stove-no-ext.jpg', $image->path);
            $this->assertFileExists(public_path('media/_test_fix/stove-no-ext.jpg'));
            $this->assertFileDoesNotExist($src);
            $this->assertStringContainsString('.jpg?v=', $image->url);

            $info = getimagesize(public_path('media/_test_fix/stove-no-ext.jpg'));
            $this->assertNotFalse($info);
            $this->assertGreaterThanOrEqual(200, min((int) $info[0], (int) $info[1]));
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
