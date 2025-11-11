<?php

namespace Tests\Unit;

use App\Models\Product;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ProductValidationTest extends TestCase
{
    protected array $validationRules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validationRules = Product::getValidationRules();
    }

    /** @test */
    public function it_validates_valid_product_data(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
            'category' => 'apparel',
            'external_id' => 'ext_123',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->passes());
        $this->assertEmpty($validator->errors()->all());
    }

    /** @test */
    public function it_requires_sku(): void
    {
        $data = [
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('sku', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_sku_max_length(): void
    {
        $data = [
            'sku' => str_repeat('A', 65), // Exceeds max 64
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('sku', $validator->errors()->toArray());
    }

    /** @test */
    public function it_requires_name(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('name', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_name_max_length(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => str_repeat('A', 256), // Exceeds max 255
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('name', $validator->errors()->toArray());
    }

    /** @test */
    public function it_requires_price(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('price', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_price_is_numeric(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 'not-a-number',
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('price', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_price_minimum_value(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => -10,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('price', $validator->errors()->toArray());
    }

    /** @test */
    public function it_accepts_zero_price(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Free Product',
            'price' => 0,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->passes());
    }

    /** @test */
    public function it_requires_currency(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'stock' => 10,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('currency', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_currency_length(): void
    {
        $dataShort = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'US', // Too short
            'stock' => 10,
            'status' => 'active',
        ];

        $dataLong = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USDD', // Too long
            'stock' => 10,
            'status' => 'active',
        ];

        $validatorShort = Validator::make($dataShort, $this->validationRules);
        $validatorLong = Validator::make($dataLong, $this->validationRules);

        $this->assertTrue($validatorShort->fails());
        $this->assertTrue($validatorLong->fails());
        $this->assertArrayHasKey('currency', $validatorShort->errors()->toArray());
        $this->assertArrayHasKey('currency', $validatorLong->errors()->toArray());
    }

    /** @test */
    public function it_requires_stock(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('stock', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_stock_is_integer(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 'not-an-integer',
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('stock', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_stock_minimum_value(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => -5,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('stock', $validator->errors()->toArray());
    }

    /** @test */
    public function it_accepts_zero_stock(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Out of Stock Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 0,
            'status' => 'active',
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->passes());
    }

    /** @test */
    public function it_requires_status(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('status', $validator->errors()->toArray());
    }

    /** @test */
    public function it_validates_status_enum_values(): void
    {
        $dataValid1 = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
        ];

        $dataValid2 = [
            'sku' => 'SKU-002',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'inactive',
        ];

        $dataInvalid = [
            'sku' => 'SKU-003',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'unknown',
        ];

        $validator1 = Validator::make($dataValid1, $this->validationRules);
        $validator2 = Validator::make($dataValid2, $this->validationRules);
        $validator3 = Validator::make($dataInvalid, $this->validationRules);

        $this->assertTrue($validator1->passes());
        $this->assertTrue($validator2->passes());
        $this->assertTrue($validator3->fails());
        $this->assertArrayHasKey('status', $validator3->errors()->toArray());
    }

    /** @test */
    public function it_allows_nullable_category(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
            'category' => null,
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->passes());
    }

    /** @test */
    public function it_validates_category_max_length(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
            'category' => str_repeat('A', 129), // Exceeds max 128
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('category', $validator->errors()->toArray());
    }

    /** @test */
    public function it_allows_nullable_external_id(): void
    {
        $data = [
            'sku' => 'SKU-001',
            'name' => 'Test Product',
            'price' => 19.99,
            'currency' => 'USD',
            'stock' => 10,
            'status' => 'active',
            'external_id' => null,
        ];

        $validator = Validator::make($data, $this->validationRules);

        $this->assertTrue($validator->passes());
    }

    /** @test */
    public function it_validates_all_fields_together(): void
    {
        $invalidData = [
            'sku' => '', // Invalid: required
            'name' => '', // Invalid: required
            'price' => -10, // Invalid: min 0
            'currency' => 'US', // Invalid: size 3
            'stock' => -5, // Invalid: min 0
            'status' => 'unknown', // Invalid: not in enum
            'category' => str_repeat('A', 129), // Invalid: max 128
        ];

        $validator = Validator::make($invalidData, $this->validationRules);

        $this->assertTrue($validator->fails());
        $errors = $validator->errors()->toArray();

        $this->assertArrayHasKey('sku', $errors);
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('price', $errors);
        $this->assertArrayHasKey('currency', $errors);
        $this->assertArrayHasKey('stock', $errors);
        $this->assertArrayHasKey('status', $errors);
        $this->assertArrayHasKey('category', $errors);
    }
}
