<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductControllerStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_requires_locations_array_for_catalogue_products()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'mobile' => '1234567890',
            'cnic' => '12345-6789012-3',
            'password' => bcrypt('password'),
        ]);

        $category = Category::create([
            'name' => 'Textiles',
        ]);

        $supplier = Supplier::create([
            'name' => 'Test Supplier',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/products', [
                'name' => 'Catalogue Product 1',
                'product_type' => 'catalogue',
                'category_id' => $category->id,
                'supplier_id' => $supplier->id,
                'is_variant_product' => false,
                'purchase_price' => 100,
                'articles' => [
                    [
                        'article_number' => 'ART-001',
                        'lots' => [
                            [
                                'lot_number' => 'LOT-001',
                                'quantity' => 10,
                                'purchase_price' => 100,
                                // missing locations array completely
                            ]
                        ]
                    ]
                ]
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['articles.0.lots.0.locations']);
    }

    public function test_store_saves_multiple_locations_for_catalogue_products()
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'mobile' => '1234567890',
            'cnic' => '12345-6789012-3',
            'password' => bcrypt('password'),
        ]);

        $category = Category::create([
            'name' => 'Textiles',
        ]);

        $supplier = Supplier::create([
            'name' => 'Test Supplier',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/products', [
                'name' => 'Catalogue Product 2',
                'product_type' => 'catalogue',
                'category_id' => $category->id,
                'supplier_id' => $supplier->id,
                'is_variant_product' => false,
                'purchase_price' => 100,
                'articles' => [
                    [
                        'article_number' => 'ART-002',
                        'lots' => [
                            [
                                'lot_number' => 'LOT-002',
                                'quantity' => 15,
                                'purchase_price' => 100,
                                'locations' => [
                                    [
                                        'warehouse_location' => 'Main Warehouse',
                                        'rack_number' => 'A1',
                                        'quantity' => 10,
                                    ],
                                    [
                                        'warehouse_location' => 'Secondary Warehouse',
                                        'rack_number' => 'B2',
                                        'quantity' => 5,
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]);

        $response->assertStatus(200);

        $product = Product::where('name', 'Catalogue Product 2')->firstOrFail();
        $this->assertEquals('catalogue', strtolower($product->type->name));

        $article = $product->articles()->firstOrFail();
        $lot = $article->activeLots()->firstOrFail();
        $this->assertEquals('LOT-002', $lot->lot_number);
        $this->assertEquals(15, $lot->quantity);

        $locations = $lot->warehouseLocations;
        $this->assertCount(2, $locations);

        $this->assertEquals('Main Warehouse', $locations[0]->warehouse_location);
        $this->assertEquals('A1', $locations[0]->rack_number);
        $this->assertEquals(10, $locations[0]->quantity);

        $this->assertEquals('Secondary Warehouse', $locations[1]->warehouse_location);
        $this->assertEquals('B2', $locations[1]->rack_number);
        $this->assertEquals(5, $locations[1]->quantity);
    }
}
