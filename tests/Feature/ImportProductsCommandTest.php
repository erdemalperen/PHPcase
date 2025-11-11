<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImportError;
use App\Models\ProductImportRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportProductsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Set test configuration
        Config::set('products.api.base_url', 'https://api.test.example');
        Config::set('products.api.token', 'test-token');
        Config::set('products.rate_limit.enabled', false); // Disable for faster tests
    }

    /** @test */
    public function it_imports_products_from_paginated_api(): void
    {
        // Fake paginated API responses
        Http::fake([
            'api.test.example/products?page=1&per_page=100' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_1',
                        'sku' => 'SKU-001',
                        'name' => 'Product 1',
                        'price' => 19.99,
                        'currency' => 'USD',
                        'stock' => 10,
                        'status' => 'active',
                        'category' => 'apparel',
                        'updated_at' => '2025-01-01T12:00:00Z',
                    ],
                    [
                        'id' => 'ext_2',
                        'sku' => 'SKU-002',
                        'name' => 'Product 2',
                        'price' => 29.99,
                        'currency' => 'USD',
                        'stock' => 5,
                        'status' => 'active',
                        'category' => 'electronics',
                        'updated_at' => '2025-01-01T12:30:00Z',
                    ],
                ],
                'page' => 1,
                'per_page' => 100,
                'total' => 5,
                'has_more' => true,
            ]),
            'api.test.example/products?page=2&per_page=100' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_3',
                        'sku' => 'SKU-003',
                        'name' => 'Product 3',
                        'price' => 39.99,
                        'currency' => 'USD',
                        'stock' => 15,
                        'status' => 'active',
                        'category' => 'books',
                        'updated_at' => '2025-01-01T13:00:00Z',
                    ],
                ],
                'page' => 2,
                'per_page' => 100,
                'total' => 5,
                'has_more' => true,
            ]),
            'api.test.example/products?page=3&per_page=100' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_4',
                        'sku' => 'SKU-004',
                        'name' => 'Product 4',
                        'price' => 49.99,
                        'currency' => 'EUR',
                        'stock' => 20,
                        'status' => 'inactive',
                        'category' => 'home',
                        'updated_at' => '2025-01-01T14:00:00Z',
                    ],
                    // Invalid product - missing required fields
                    [
                        'id' => 'ext_5',
                        'sku' => 'SKU-005',
                        'name' => '', // Invalid: empty name
                        'price' => -10, // Invalid: negative price
                        'currency' => 'US', // Invalid: wrong size
                        'stock' => -5, // Invalid: negative stock
                        'status' => 'unknown', // Invalid: not in enum
                        'category' => 'misc',
                        'updated_at' => '2025-01-01T15:00:00Z',
                    ],
                ],
                'page' => 3,
                'per_page' => 100,
                'total' => 5,
                'has_more' => false,
            ]),
        ]);

        $this->artisan('products:import')
            ->assertSuccessful();

        // Assert valid products were imported
        $this->assertDatabaseHas('products', ['sku' => 'SKU-001', 'name' => 'Product 1']);
        $this->assertDatabaseHas('products', ['sku' => 'SKU-002', 'name' => 'Product 2']);
        $this->assertDatabaseHas('products', ['sku' => 'SKU-003', 'name' => 'Product 3']);
        $this->assertDatabaseHas('products', ['sku' => 'SKU-004', 'name' => 'Product 4']);

        // Assert invalid product was not imported
        $this->assertDatabaseMissing('products', ['sku' => 'SKU-005']);

        // Assert error was logged for invalid product
        $this->assertDatabaseHas('product_import_errors', ['sku' => 'SKU-005']);

        // Verify counts
        $this->assertEquals(4, Product::count());
        $this->assertEquals(1, ProductImportError::count());

        // Verify import run was created and completed
        $run = ProductImportRun::first();
        $this->assertNotNull($run);
        $this->assertEquals('completed', $run->status);
        $this->assertEquals(4, $run->total_imported);
        $this->assertEquals(1, $run->total_failed);
    }

    /** @test */
    public function it_updates_existing_products_on_duplicate_sku(): void
    {
        // Create existing product
        Product::create([
            'external_id' => 'ext_1',
            'sku' => 'SKU-001',
            'name' => 'Old Name',
            'price' => 10.00,
            'currency' => 'USD',
            'stock' => 5,
            'status' => 'active',
        ]);

        Http::fake([
            'api.test.example/products*' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_1',
                        'sku' => 'SKU-001',
                        'name' => 'Updated Name',
                        'price' => 19.99,
                        'currency' => 'USD',
                        'stock' => 10,
                        'status' => 'active',
                        'category' => 'apparel',
                        'updated_at' => '2025-01-01T12:00:00Z',
                    ],
                ],
                'page' => 1,
                'per_page' => 100,
                'total' => 1,
                'has_more' => false,
            ]),
        ]);

        $this->artisan('products:import')
            ->assertSuccessful();

        // Assert product was updated, not duplicated
        $this->assertEquals(1, Product::count());
        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-001',
            'name' => 'Updated Name',
            'price' => 19.99,
        ]);
    }

    /** @test */
    public function it_handles_resume_from_incomplete_run(): void
    {
        // Create an incomplete run
        $run = ProductImportRun::create([
            'started_at' => now()->subHour(),
            'status' => 'running',
            'last_page' => 1,
            'total_imported' => 2,
            'total_failed' => 0,
            'options' => ['since' => null, 'start_page' => 1],
        ]);

        // Fake API - should start from page 2
        Http::fake([
            'api.test.example/products?page=2&per_page=100' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_3',
                        'sku' => 'SKU-003',
                        'name' => 'Product 3',
                        'price' => 39.99,
                        'currency' => 'USD',
                        'stock' => 15,
                        'status' => 'active',
                        'category' => 'books',
                        'updated_at' => '2025-01-01T13:00:00Z',
                    ],
                ],
                'page' => 2,
                'per_page' => 100,
                'total' => 3,
                'has_more' => false,
            ]),
        ]);

        $this->artisan('products:import --resume')
            ->expectsOutput("Resuming import run #{$run->id} from page 1")
            ->assertSuccessful();

        // Verify product from page 2 was imported
        $this->assertDatabaseHas('products', ['sku' => 'SKU-003']);

        // Verify run was marked completed
        $run->refresh();
        $this->assertEquals('completed', $run->status);
        $this->assertEquals(3, $run->total_imported);
    }

    /** @test */
    public function it_handles_retry_on_429_rate_limit(): void
    {
        Config::set('products.rate_limit.enabled', true);

        Http::fake([
            'api.test.example/products*' => Http::sequence()
                ->push(['data' => [], 'has_more' => false], 429, ['Retry-After' => '1'])
                ->push([
                    'data' => [
                        [
                            'id' => 'ext_1',
                            'sku' => 'SKU-001',
                            'name' => 'Product 1',
                            'price' => 19.99,
                            'currency' => 'USD',
                            'stock' => 10,
                            'status' => 'active',
                            'category' => 'apparel',
                            'updated_at' => '2025-01-01T12:00:00Z',
                        ],
                    ],
                    'page' => 1,
                    'per_page' => 100,
                    'total' => 1,
                    'has_more' => false,
                ]),
        ]);

        $this->artisan('products:import')
            ->expectsOutputToContain('Rate limited by API')
            ->assertSuccessful();

        $this->assertDatabaseHas('products', ['sku' => 'SKU-001']);
    }

    /** @test */
    public function it_handles_retry_on_500_server_error(): void
    {
        Http::fake([
            'api.test.example/products*' => Http::sequence()
                ->push(['error' => 'Server error'], 500)
                ->push([
                    'data' => [
                        [
                            'id' => 'ext_1',
                            'sku' => 'SKU-001',
                            'name' => 'Product 1',
                            'price' => 19.99,
                            'currency' => 'USD',
                            'stock' => 10,
                            'status' => 'active',
                            'category' => 'apparel',
                            'updated_at' => '2025-01-01T12:00:00Z',
                        ],
                    ],
                    'page' => 1,
                    'per_page' => 100,
                    'total' => 1,
                    'has_more' => false,
                ]),
        ]);

        $this->artisan('products:import')
            ->expectsOutputToContain('Server error')
            ->assertSuccessful();

        $this->assertDatabaseHas('products', ['sku' => 'SKU-001']);
    }

    /** @test */
    public function it_runs_in_dry_run_mode_without_database_writes(): void
    {
        Http::fake([
            'api.test.example/products*' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_1',
                        'sku' => 'SKU-001',
                        'name' => 'Product 1',
                        'price' => 19.99,
                        'currency' => 'USD',
                        'stock' => 10,
                        'status' => 'active',
                        'category' => 'apparel',
                        'updated_at' => '2025-01-01T12:00:00Z',
                    ],
                ],
                'page' => 1,
                'per_page' => 100,
                'total' => 1,
                'has_more' => false,
            ]),
        ]);

        $this->artisan('products:import --dry-run')
            ->expectsOutputToContain('DRY RUN MODE')
            ->expectsOutputToContain('[DRY-RUN] Would create product: SKU-001')
            ->assertSuccessful();

        // Assert no products were created
        $this->assertEquals(0, Product::count());
        $this->assertEquals(0, ProductImportRun::count());
    }

    /** @test */
    public function it_validates_distinct_skus_within_batch(): void
    {
        Http::fake([
            'api.test.example/products*' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_1',
                        'sku' => 'SKU-DUPLICATE',
                        'name' => 'Product 1',
                        'price' => 19.99,
                        'currency' => 'USD',
                        'stock' => 10,
                        'status' => 'active',
                        'category' => 'apparel',
                        'updated_at' => '2025-01-01T12:00:00Z',
                    ],
                    [
                        'id' => 'ext_2',
                        'sku' => 'SKU-DUPLICATE', // Duplicate within same batch
                        'name' => 'Product 2',
                        'price' => 29.99,
                        'currency' => 'USD',
                        'stock' => 5,
                        'status' => 'active',
                        'category' => 'electronics',
                        'updated_at' => '2025-01-01T12:30:00Z',
                    ],
                ],
                'page' => 1,
                'per_page' => 100,
                'total' => 2,
                'has_more' => false,
            ]),
        ]);

        $this->artisan('products:import')
            ->assertSuccessful();

        // Both should fail validation due to duplicate SKU
        $this->assertEquals(2, ProductImportError::count());
        $this->assertDatabaseHas('product_import_errors', ['sku' => 'SKU-DUPLICATE']);
    }

    /** @test */
    public function it_logs_validation_errors(): void
    {
        Http::fake([
            'api.test.example/products*' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_1',
                        'sku' => '', // Missing SKU
                        'name' => 'Product 1',
                        'price' => 19.99,
                        'currency' => 'USD',
                        'stock' => 10,
                        'status' => 'active',
                        'category' => 'apparel',
                        'updated_at' => '2025-01-01T12:00:00Z',
                    ],
                ],
                'page' => 1,
                'per_page' => 100,
                'total' => 1,
                'has_more' => false,
            ]),
        ]);

        $this->artisan('products:import')
            ->assertSuccessful();

        $error = ProductImportError::first();
        $this->assertNotNull($error);
        $this->assertArrayHasKey('sku', $error->errors);
        $this->assertEquals('ext_1', $error->external_id);
    }

    /** @test */
    public function it_continues_after_errors_by_default(): void
    {
        Http::fake([
            'api.test.example/products*' => Http::response([
                'data' => [
                    [
                        'id' => 'ext_1',
                        'sku' => 'SKU-001',
                        'name' => 'Valid Product',
                        'price' => 19.99,
                        'currency' => 'USD',
                        'stock' => 10,
                        'status' => 'active',
                        'category' => 'apparel',
                        'updated_at' => '2025-01-01T12:00:00Z',
                    ],
                    [
                        'id' => 'ext_2',
                        'sku' => '', // Invalid
                        'name' => 'Invalid Product',
                        'price' => 29.99,
                        'currency' => 'USD',
                        'stock' => 5,
                        'status' => 'active',
                        'category' => 'electronics',
                        'updated_at' => '2025-01-01T12:30:00Z',
                    ],
                    [
                        'id' => 'ext_3',
                        'sku' => 'SKU-003',
                        'name' => 'Another Valid Product',
                        'price' => 39.99,
                        'currency' => 'USD',
                        'stock' => 15,
                        'status' => 'active',
                        'category' => 'books',
                        'updated_at' => '2025-01-01T13:00:00Z',
                    ],
                ],
                'page' => 1,
                'per_page' => 100,
                'total' => 3,
                'has_more' => false,
            ]),
        ]);

        $this->artisan('products:import')
            ->assertSuccessful();

        // Valid products should be imported
        $this->assertEquals(2, Product::count());
        $this->assertDatabaseHas('products', ['sku' => 'SKU-001']);
        $this->assertDatabaseHas('products', ['sku' => 'SKU-003']);

        // Invalid product should be logged
        $this->assertEquals(1, ProductImportError::count());
    }
}
