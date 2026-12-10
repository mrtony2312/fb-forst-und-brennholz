<?php

namespace Tests\Unit\Merchant;

use App\Domain\Merchant\GoogleProductMapper;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleProductMapperTest extends TestCase
{
    use RefreshDatabase;

    public function test_maps_eligible_product(): void
    {
        $product = Product::factory()->create(['price' => 29.99, 'sku' => 'SKU-1']);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'assets/images/demo/01.jpg',
            'is_primary' => true,
            'position' => 0,
        ]);
        $product->load('images', 'categories');

        $dto = app(GoogleProductMapper::class)->map($product);

        $this->assertNotNull($dto);
        $this->assertSame((string) $product->id, $dto->id);
        $this->assertSame('29.99 EUR', $dto->price);
        $this->assertSame('in_stock', $dto->availability);
        $this->assertSame('SKU-1', $dto->mpn);
        $this->assertNull($dto->gtin);
    }

    public function test_skips_zero_price(): void
    {
        $product = Product::factory()->create(['price' => 0]);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'assets/images/demo/01.jpg',
            'is_primary' => true,
        ]);
        $product->load('images');

        $this->assertNull(app(GoogleProductMapper::class)->map($product));
    }

    public function test_skips_wholesale_truck_load(): void
    {
        $product = Product::factory()->create([
            'name' => 'LKW-Ladung Brennholz',
            'price' => 7560,
        ]);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'assets/images/demo/01.jpg',
            'is_primary' => true,
        ]);
        $product->load('images');

        $this->assertNull(app(GoogleProductMapper::class)->map($product));

        $half = Product::factory()->create([
            'name' => 'Halber Brennholz-LKW',
            'price' => 3780,
        ]);
        ProductImage::query()->create([
            'product_id' => $half->id,
            'path' => 'assets/images/demo/01.jpg',
            'is_primary' => true,
        ]);
        $half->load('images');

        $this->assertNull(app(GoogleProductMapper::class)->map($half));
    }

    public function test_uses_manufacturer_brand_when_the_name_starts_with_it(): void
    {
        $product = Product::factory()->create([
            'name' => 'FM Kaminofen',
            'price' => 325.63,
            'sku' => 'FM-1',
        ]);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'assets/images/demo/01.jpg',
            'is_primary' => true,
        ]);
        $product->load('images', 'categories');

        $dto = app(GoogleProductMapper::class)->map($product);

        $this->assertNotNull($dto);
        $this->assertSame('FM', $dto->brand);
        $this->assertStringStartsWith('FM ', $dto->title);
    }
}
