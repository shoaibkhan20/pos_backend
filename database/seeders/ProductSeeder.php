<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\CatalogProductArticle;
use App\Models\CatalogProductArticleLot;
use App\Models\CatalogueColor;
use App\Models\CatalogueProductAttribute;
use App\Models\CatalogueShape;
use App\Models\Category;
use App\Models\CustomerType;
use App\Models\Image;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\SupplierAccount;
use App\Models\TaxType;
use App\Models\Unit;
use App\Models\VariantValue;
use App\Http\Services\SupplierLedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Resolve SupplierLedgerService
        $ledgerService = app(SupplierLedgerService::class);

        // 2. Fetch prerequisite entities
        $electronics = Category::where('name', 'Electronics')->first();
        $clothing = Category::where('name', 'Clothing')->first();
        $groceries = Category::where('name', 'Groceries')->first();
        $wallpaper = Category::where('name', 'Wallpaper')->first();

        // Check if categories are seeded. If not, create them.
        if (!$electronics) $electronics = Category::create(['name' => 'Electronics']);
        if (!$clothing) $clothing = Category::create(['name' => 'Clothing']);
        if (!$groceries) $groceries = Category::create(['name' => 'Groceries']);
        if (!$wallpaper) $wallpaper = Category::create(['name' => 'Wallpaper']);

        $nestle = Brand::where('name', 'Nestle')->first();
        if (!$nestle) $nestle = Brand::create(['name' => 'Nestle']);
        
        $samsung = Brand::firstOrCreate(['name' => 'Samsung']);
        $nike = Brand::firstOrCreate(['name' => 'Nike']);

        $singleType = ProductType::where('name', 'Single')->first();
        if (!$singleType) $singleType = ProductType::create(['name' => 'Single', 'description' => 'Single items']);

        $variableType = ProductType::where('name', 'Variable')->first();
        if (!$variableType) $variableType = ProductType::create(['name' => 'Variable', 'description' => 'multi variant items']);

        $catalogueType = ProductType::where('name', 'Catalogue')->first();
        if (!$catalogueType) $catalogueType = ProductType::create(['name' => 'Catalogue', 'description' => 'catalogue books']);

        $pieceUnit = Unit::where('name', 'Piece')->first();
        if (!$pieceUnit) $pieceUnit = Unit::create(['name' => 'Piece', 'abbreviation' => 'pc']);

        $gstTax = TaxType::where('name', 'GST')->first();
        if (!$gstTax) $gstTax = TaxType::create(['name' => 'GST', 'rate' => 18.00]);

        $walkInCustomer = CustomerType::where('name', 'walk-in')->first();
        if (!$walkInCustomer) $walkInCustomer = CustomerType::create(['name' => 'walk-in']);

        // Ensure default supplier exists
        $supplier = Supplier::firstOrCreate(
            ['email' => 'supplier@example.com'],
            [
                'name' => 'Default Supplier',
                'phone' => '1234567890',
                'company_name' => 'Supplier Co.',
                'address' => 'Supplier Address'
            ]
        );

        // Catalogue attributes
        $rectangleShape = CatalogueShape::firstOrCreate(['name' => 'Rectangle']);
        $squareShape = CatalogueShape::firstOrCreate(['name' => 'Square']);
        $crimsonColor = CatalogueColor::firstOrCreate(['name' => 'Crimson'], ['hex_code' => '#DC143C']);
        $navyColor = CatalogueColor::firstOrCreate(['name' => 'Navy'], ['hex_code' => '#000080']);

        // Color and size variant values
        $redVal = VariantValue::where('value', 'Red')->first();
        $blueVal = VariantValue::where('value', 'Blue')->first();
        $smallVal = VariantValue::where('value', 'Small')->first();
        $mediumVal = VariantValue::where('value', 'Medium')->first();

        // Fallback checks for VariantValues if not seeded
        $colorAttr = \App\Models\VariantAttribute::firstOrCreate(['name' => 'Color'], ['display_order' => 1]);
        $sizeAttr = \App\Models\VariantAttribute::firstOrCreate(['name' => 'Size'], ['display_order' => 2]);

        if (!$redVal) $redVal = VariantValue::create(['attribute_id' => $colorAttr->id, 'value' => 'Red', 'display_order' => 1]);
        if (!$blueVal) $blueVal = VariantValue::create(['attribute_id' => $colorAttr->id, 'value' => 'Blue', 'display_order' => 2]);
        if (!$smallVal) $smallVal = VariantValue::create(['attribute_id' => $sizeAttr->id, 'value' => 'Small', 'display_order' => 1]);
        if (!$mediumVal) $mediumVal = VariantValue::create(['attribute_id' => $sizeAttr->id, 'value' => 'Medium', 'display_order' => 2]);

        // Define products array
        $productsToSeed = [
            [
                'name' => 'Nestle Pure Life Water 1.5L',
                'type' => 'Single',
                'product_type_id' => $singleType->id,
                'category_id' => $groceries->id,
                'brand_id' => $nestle->id,
                'unit_id' => $pieceUnit->id,
                'unit_value' => '1.5',
                'base_unit_name' => 'liter',
                'base_unit_value' => 1,
                'tax_type_id' => $gstTax->id,
                'applicable_tax' => 18.00,
                'is_variant_product' => false,
                'description' => 'Clean bottled drinking water.',
                'image' => 'products/nestle_water.jpg',
                'purchase_price' => 35.00,
                'prices' => [
                    ['customer_type_id' => $walkInCustomer->id, 'price' => 50.00]
                ],
                'quantity' => 100,
                'warehouse_location' => 'Aisle A',
                'rack_number' => 'Row 1',
                'lot_number' => 'LOT-W01',
            ],
            [
                'name' => 'Samsung Galaxy S24 Ultra',
                'type' => 'Single',
                'product_type_id' => $singleType->id,
                'category_id' => $electronics->id,
                'brand_id' => $samsung->id,
                'unit_id' => $pieceUnit->id,
                'unit_value' => '1',
                'base_unit_name' => 'piece',
                'base_unit_value' => 1,
                'tax_type_id' => $gstTax->id,
                'applicable_tax' => 18.00,
                'is_variant_product' => false,
                'description' => 'Flagship Android smartphone with AI capabilities.',
                'image' => 'products/samsung_s24.jpg',
                'purchase_price' => 100000.00,
                'prices' => [
                    ['customer_type_id' => $walkInCustomer->id, 'price' => 120000.00]
                ],
                'quantity' => 10,
                'warehouse_location' => 'Aisle B',
                'rack_number' => 'Row 2',
                'lot_number' => 'LOT-S01',
            ],
            [
                'name' => 'Gold Pattern Wallpaper Roll',
                'type' => 'Single',
                'product_type_id' => $singleType->id,
                'category_id' => $wallpaper->id,
                'brand_id' => null,
                'unit_id' => $pieceUnit->id,
                'unit_value' => '1',
                'base_unit_name' => 'roll',
                'base_unit_value' => 1,
                'tax_type_id' => $gstTax->id,
                'applicable_tax' => 18.00,
                'is_variant_product' => false,
                'description' => 'Elegant textured wall covering with gold patterns.',
                'image' => 'products/gold_wallpaper.jpg',
                'purchase_price' => 1000.00,
                'prices' => [
                    ['customer_type_id' => $walkInCustomer->id, 'price' => 1500.00]
                ],
                'quantity' => 50,
                'warehouse_location' => 'Aisle C',
                'rack_number' => 'Row 3',
                'lot_number' => 'LOT-WP01',
            ],
            [
                'name' => 'Classic Polo T-Shirt',
                'type' => 'Variable',
                'product_type_id' => $variableType->id,
                'category_id' => $clothing->id,
                'brand_id' => $nike->id,
                'unit_id' => $pieceUnit->id,
                'unit_value' => '1',
                'base_unit_name' => 'piece',
                'base_unit_value' => 1,
                'tax_type_id' => $gstTax->id,
                'applicable_tax' => 18.00,
                'is_variant_product' => true,
                'description' => 'Premium quality cotton polo shirts in different variations.',
                'image' => 'products/polo_tshirt.jpg',
                'purchase_price' => 1500.00,
                'prices' => [
                    ['customer_type_id' => $walkInCustomer->id, 'price' => 2500.00]
                ],
                'variants' => [
                    ['variant_value_id' => $redVal->id, 'quantity' => 20],
                    ['variant_value_id' => $blueVal->id, 'quantity' => 25],
                    ['variant_value_id' => $smallVal->id, 'quantity' => 15],
                    ['variant_value_id' => $mediumVal->id, 'quantity' => 30],
                ]
            ],
            [
                'name' => 'Summer Trends Catalogue Book',
                'type' => 'Catalogue',
                'product_type_id' => $catalogueType->id,
                'category_id' => $clothing->id,
                'brand_id' => null,
                'unit_id' => $pieceUnit->id,
                'unit_value' => '1',
                'base_unit_name' => 'book',
                'base_unit_value' => 1,
                'tax_type_id' => $gstTax->id,
                'applicable_tax' => 18.00,
                'is_variant_product' => false,
                'description' => 'Catalogue showcasing the summer apparel trends.',
                'purchase_price' => 50.00,
                'prices' => [
                    ['customer_type_id' => $walkInCustomer->id, 'price' => 80.00]
                ],
                'articles' => [
                    [
                        'article_number' => 'ART-001',
                        'image' => 'products/art001.jpg',
                        'shape_id' => $rectangleShape->id,
                        'color_id' => $crimsonColor->id,
                        'lots' => [
                            [
                                'lot_number' => 'LOT-X01',
                                'quantity' => 100,
                                'purchase_price' => 45.00,
                                'locations' => [
                                    ['warehouse_location' => 'Warehouse A', 'rack_number' => 'Rack 1', 'quantity' => 100]
                                ],
                                'supplier_id' => $supplier->id,
                                'description' => 'First lot of ART-001.'
                            ]
                        ]
                    ],
                    [
                        'article_number' => 'ART-002',
                        'image' => 'products/art002.jpg',
                        'shape_id' => $squareShape->id,
                        'color_id' => $navyColor->id,
                        'lots' => [
                            [
                                'lot_number' => 'LOT-Y02',
                                'quantity' => 150,
                                'purchase_price' => 55.00,
                                'locations' => [
                                    ['warehouse_location' => 'Warehouse B', 'rack_number' => 'Rack 2', 'quantity' => 150]
                                ],
                                'supplier_id' => $supplier->id,
                                'description' => 'First lot of ART-002.'
                            ]
                        ]
                    ]
                ]
            ]
        ];

        // Seed products
        foreach ($productsToSeed as $prodData) {
            DB::transaction(function () use ($prodData, $supplier, $ledgerService) {
                // Generate sku_prefix based on Category
                $category = Category::findOrFail($prodData['category_id']);
                $categoryName = strtoupper($category->name);
                $lastProduct = Product::where('category_id', $category->id)
                    ->whereNotNull('sku_prefix')
                    ->orderBy('id', 'desc')
                    ->first();
                $nextNumber = ($lastProduct && preg_match('/-(\d+)$/', $lastProduct->sku_prefix, $matches))
                    ? (int) $matches[1] + 1
                    : 1;
                $skuPrefix = $categoryName . '-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

                // Create base product
                $product = Product::create([
                    'name' => $prodData['name'],
                    'sku_prefix' => $skuPrefix,
                    'product_type_id' => $prodData['product_type_id'],
                    'category_id' => $prodData['category_id'],
                    'brand_id' => $prodData['brand_id'],
                    'unit_id' => $prodData['unit_id'],
                    'unit_value' => $prodData['unit_value'],
                    'base_unit_name' => $prodData['base_unit_name'],
                    'base_unit_value' => $prodData['base_unit_value'],
                    'tax_type_id' => $prodData['tax_type_id'],
                    'description' => $prodData['description'],
                    'applicable_tax' => $prodData['applicable_tax'],
                    'is_variant_product' => $prodData['is_variant_product'],
                    'barcode' => Str::random(10),
                ]);

                // Product Prices
                foreach ($prodData['prices'] as $p) {
                    ProductPrice::create([
                        'customer_type_id' => $p['customer_type_id'],
                        'product_id' => $product->id,
                        'price' => $p['price'],
                    ]);
                }

                // Polymorphic primary image
                if (!empty($prodData['image']) && $prodData['type'] !== 'Catalogue') {
                    $product->images()->create([
                        'image_url' => $prodData['image'],
                        'display_order' => 0,
                        'is_primary' => true,
                    ]);
                }

                // Header for Auto-Purchase
                $purchasePrice = $prodData['purchase_price'];
                $purchase = Purchase::create([
                    'supplier_id'    => $supplier->id,
                    'invoice_no'     => null,
                    'invoice_date'   => now()->toDateString(),
                    'total_amount'   => 0,
                    'due_amount'     => 0,
                    'status'         => 'received',
                    'payment_status' => 'due',
                    'notes'          => 'Auto-created on product seeding',
                ]);

                $totalPurchaseAmount = 0;

                // Handle product variations and catalogue lots (without ProductBatch/BatchVariant)
                if ($prodData['type'] === 'Variable') {
                    foreach ($prodData['variants'] as $v) {
                        $variantValue = VariantValue::findOrFail($v['variant_value_id']);
                        $autoSku = strtoupper($product->sku_prefix . '-' . Str::slug($variantValue->value ?? 'VARIANT', '-'));

                        $variant = ProductVariant::create([
                            'product_id' => $product->id,
                            'variant_value_id' => $v['variant_value_id'],
                            'sku' => $autoSku,
                            'is_active' => true,
                        ]);

                        if ($v['quantity'] > 0) {
                            // Stock Lot
                            StockLot::create([
                                'itemable_type' => ProductVariant::class,
                                'itemable_id' => $variant->id,
                                'quantity' => $v['quantity'],
                                'remaining_qty' => $v['quantity'],
                                'cost_price' => $purchasePrice,
                                'source' => 'Add Product',
                                'supplier_id' => $supplier->id,
                            ]);

                            // Purchase Item
                            PurchaseItem::create([
                                'purchase_id'       => $purchase->id,
                                'itemable_type'     => ProductVariant::class,
                                'itemable_id'       => $variant->id,
                                'batch_id'          => null,
                                'quantity'          => $v['quantity'],
                                'received_quantity'  => $v['quantity'],
                                'tax_percent'       => $prodData['applicable_tax'],
                                'status'            => 'received',
                            ]);

                            $totalPurchaseAmount += ($v['quantity'] * $purchasePrice);
                        }

                        // Inventory
                        Inventory::create([
                            'variant_id' => $variant->id,
                            'current_stock' => $v['quantity'],
                            'low_stock_threshold' => 5,
                            'reorder_level' => 10,
                            'last_restocked' => now(),
                        ]);
                    }
                } elseif ($prodData['type'] === 'Catalogue') {
                    foreach ($prodData['articles'] as $artData) {
                        $article = CatalogProductArticle::create([
                            'product_id' => $product->id,
                            'article_number' => $artData['article_number'],
                            'is_active' => true,
                        ]);

                        if (!empty($artData['image'])) {
                            $article->images()->create([
                                'image_url' => $artData['image'],
                                'display_order' => 0,
                                'is_primary' => true,
                            ]);
                        }

                        foreach ($artData['lots'] as $lotData) {
                            $createdLot = CatalogProductArticleLot::create([
                                'article_id' => $article->id,
                                'lot_number' => $lotData['lot_number'],
                                'quantity' => $lotData['quantity'],
                                'description' => $lotData['description'] ?? null,
                                'supplier_id' => $lotData['supplier_id'],
                                'is_active' => true,
                            ]);

                            foreach ($lotData['locations'] as $locData) {
                                $createdLot->warehouseLocations()->create([
                                    'warehouse_location' => $locData['warehouse_location'],
                                    'rack_number' => $locData['rack_number'],
                                    'quantity' => $locData['quantity'],
                                ]);
                            }

                            if ($lotData['quantity'] > 0) {
                                // Stock Lot
                                StockLot::create([
                                    'itemable_type' => CatalogProductArticleLot::class,
                                    'itemable_id' => $createdLot->id,
                                    'quantity' => $lotData['quantity'],
                                    'remaining_qty' => $lotData['quantity'],
                                    'cost_price' => $lotData['purchase_price'] ?? $purchasePrice,
                                    'source' => 'Add Product',
                                    'supplier_id' => $supplier->id,
                                ]);

                                // Purchase Item
                                PurchaseItem::create([
                                    'purchase_id'       => $purchase->id,
                                    'itemable_type'     => CatalogProductArticleLot::class,
                                    'itemable_id'       => $createdLot->id,
                                    'batch_id'          => null,
                                    'quantity'          => $lotData['quantity'],
                                    'received_quantity'  => $lotData['quantity'],
                                    'tax_percent'       => $prodData['applicable_tax'],
                                    'status'            => 'received',
                                ]);
                                $totalPurchaseAmount += ($lotData['quantity'] * ($lotData['purchase_price'] ?? $purchasePrice));
                            }
                        }
                        // Shapes and Colors attributes
                        if (!empty($artData['shape_id'])) {
                            CatalogueProductAttribute::create([
                                'article_id' => $article->id,
                                'attributable_id' => $artData['shape_id'],
                                'attributable_type' => CatalogueShape::class,
                            ]);
                        }

                        if (!empty($artData['color_id'])) {
                            CatalogueProductAttribute::create([
                                'article_id' => $article->id,
                                'attributable_id' => $artData['color_id'],
                                'attributable_type' => CatalogueColor::class,
                            ]);
                        }
                    }
                } else {
                    // Single Product Type
                    $autoSku = strtoupper($product->sku_prefix);
                    $variant = ProductVariant::create([
                        'product_id' => $product->id,
                        'variant_value_id' => null,
                        'sku' => $autoSku,
                        'is_active' => true,
                    ]);
                    if ($prodData['quantity'] > 0) {
                        // Stock Lot
                        StockLot::create([
                            'itemable_type' => ProductVariant::class,
                            'itemable_id' => $variant->id,
                            'quantity' => $prodData['quantity'],
                            'remaining_qty' => $prodData['quantity'],
                            'cost_price' => $purchasePrice,
                            'source' => 'Add Product',
                            'supplier_id' => $supplier->id,
                        ]);
                        // Purchase Item
                        PurchaseItem::create([
                            'purchase_id'       => $purchase->id,
                            'itemable_type'     => ProductVariant::class,
                            'itemable_id'       => $variant->id,
                            'batch_id'          => null,
                            'quantity'          => $prodData['quantity'],
                            'received_quantity'  => $prodData['quantity'],
                            'tax_percent'       => $prodData['applicable_tax'],
                            'status'            => 'received',
                        ]);
                        $totalPurchaseAmount += ($prodData['quantity'] * $purchasePrice);
                    }
                    // Inventory
                    Inventory::create([
                        'variant_id' => $variant->id,
                        'current_stock' => $prodData['quantity'],
                        'low_stock_threshold' => 5,
                        'reorder_level' => 10,
                        'last_restocked' => now(),
                    ]);
                }

                // Update Purchase totals
                $purchase->update([
                    'total_amount' => $totalPurchaseAmount,
                    'due_amount'   => $totalPurchaseAmount,
                ]);

                // Debit supplier account
                if ($totalPurchaseAmount > 0) {
                    $account = SupplierAccount::firstOrCreate(
                        ['supplier_id' => $supplier->id],
                        ['balance'     => 0]
                    );

                    $ledgerService->debit(
                        $account,
                        $totalPurchaseAmount,
                        $purchase->id,
                        null,
                        'Initial stock purchase — ' . $product->name
                    );
                }
            });
        }
    }
}
