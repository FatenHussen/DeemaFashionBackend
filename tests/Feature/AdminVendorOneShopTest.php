<?php

namespace Tests\Feature;

use App\Enums\ProductApprovalStatus;
use App\Http\Requests\Admin\Product\StoreRequest;
use App\Http\Requests\Admin\Shop\StoreRequest as ShopStoreRequest;
use App\Http\Requests\Admin\Shop\UpdateRequest as ShopUpdateRequest;
use App\Http\Requests\Admin\Vendor\StoreRequest as VendorStoreRequest;
use App\Models\Category;
use App\Models\Language;
use App\Models\Product;
use App\Models\Shop;
use App\Models\Vendor;
use App\Services\Admin\ProductService;
use App\Services\Admin\ShopService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminVendorOneShopTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_cannot_have_a_second_shop(): void
    {
        $vendor = $this->createVendor();
        Shop::create([
            'name' => ['en' => 'Store', 'ar' => 'متجر'],
            'email' => 'store@example.com',
            'vendor_id' => $vendor->id,
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        app(ShopService::class)->create([
            'vendor_id' => $vendor->id,
            'name' => ['en' => 'Second', 'ar' => 'ثاني'],
            'email' => 'second@example.com',
        ]);
    }

    public function test_shop_create_with_owner_fields_creates_vendor(): void
    {
        $resource = app(ShopService::class)->create([
            'name' => ['en' => 'Ahmad Store', 'ar' => 'متجر أحمد'],
            'email' => 'ahmad@example.com',
            'owner_name' => 'Ahmad',
            'owner_phone' => '0501234567',
            'commercial_register' => 'CR-100',
            'contract_date' => '2026-12-04',
            'contract_number' => 'CNT-UNIFIED-1',
            'contract_duration_months' => 12,
        ]);

        $shop = Shop::with('vendor')->findOrFail($resource->id);

        $this->assertSame('ahmad@example.com', $shop->email);
        $this->assertSame('Ahmad Store', $shop->getTranslation('name', 'en'));
        $this->assertSame('Ahmad', $shop->vendor->owner_name);
        $this->assertSame('0501234567', $shop->vendor->owner_phone);
        $this->assertSame('CR-100', $shop->vendor->commercial_register);
        $this->assertSame('2026-12-04', $shop->vendor->contract_date->toDateString());
        $this->assertSame('CNT-UNIFIED-1', $shop->vendor->contract_number);
        $this->assertSame(12, (int) $shop->vendor->contract_duration_months);
        $this->assertSame('Ahmad', $shop->vendor->getTranslation('name', 'en'));
        $this->assertSame(1, Shop::query()->where('vendor_id', $shop->vendor_id)->count());
    }

    public function test_shop_create_allows_empty_optional_payload(): void
    {
        $resource = app(ShopService::class)->create([]);

        $shop = Shop::with('vendor')->findOrFail($resource->id);

        $this->assertNotNull($shop->vendor_id);
        $this->assertNull($shop->vendor->owner_name);
        $this->assertNull($shop->vendor->contract_date);
        $this->assertNull($shop->vendor->contract_number);
        $this->assertNull($shop->vendor->contract_duration_months);
        $this->assertSame('', $shop->getTranslation('name', 'ar', false));
        $this->assertSame('', $shop->getTranslation('name', 'en', false));
        $this->assertSame('—', $shop->vendor->getTranslation('name', 'en', false));
    }

    public function test_shop_update_syncs_owner_fields_to_vendor(): void
    {
        $vendor = $this->createVendor();
        $shop = Shop::create([
            'name' => ['en' => 'Store', 'ar' => 'متجر'],
            'email' => 'sync@example.com',
            'vendor_id' => $vendor->id,
            'is_active' => true,
        ]);

        app(ShopService::class)->update($shop->id, [
            'owner_name' => 'New Owner',
            'contract_number' => 'CNT-UPDATED',
        ]);

        $vendor->refresh();
        $shop->refresh();

        $this->assertSame('New Owner', $vendor->owner_name);
        $this->assertSame('CNT-UPDATED', $vendor->contract_number);
        $this->assertSame('Store', $shop->getTranslation('name', 'en'));
    }

    public function test_shop_store_request_clears_blank_vendor_id(): void
    {
        $request = $this->validateForm(ShopStoreRequest::class, '/api/admin/shops', 'POST', [
            'vendor_id' => '0',
            'owner_name' => 'Ahmad',
        ]);

        $this->assertNull($request->input('vendor_id'));
        $this->assertSame('Ahmad', $request->validated()['owner_name']);
    }

    public function test_vendor_store_request_fills_name_from_owner_when_omitted(): void
    {
        $request = $this->validateForm(VendorStoreRequest::class, '/api/admin/vendors', 'POST', [
            'owner_name' => 'Ahmad',
        ]);

        $this->assertSame(['ar' => 'Ahmad', 'en' => 'Ahmad'], $request->validated()['name']);
        $this->assertArrayNotHasKey('contract_number', $request->validated());
    }

    public function test_shop_update_request_ignores_current_vendor_contract_number(): void
    {
        $vendor = $this->createVendor();
        $shop = Shop::create([
            'name' => ['en' => 'Store', 'ar' => 'متجر'],
            'email' => 'update-request@example.com',
            'vendor_id' => $vendor->id,
            'is_active' => true,
        ]);

        $request = $this->validateForm(
            ShopUpdateRequest::class,
            '/api/admin/shops/{shop}',
            'PUT',
            ['contract_number' => $vendor->contract_number],
            ['shop' => (string) $shop->id]
        );

        $this->assertSame($vendor->contract_number, $request->validated()['contract_number']);
    }

    public function test_shop_product_links_all_variants_when_only_shop_id_is_sent(): void
    {
        $vendor = $this->createVendor();
        $category = $this->createCategory();
        $shop = Shop::create([
            'name' => ['en' => 'Store', 'ar' => 'متجر'],
            'email' => 'store-product@example.com',
            'vendor_id' => $vendor->id,
            'is_active' => true,
        ]);

        $resource = app(ProductService::class)->create([
            'category_id' => $category->id,
            'sale_channel' => 'shop',
            'shop_id' => $shop->id,
            'name' => ['en' => 'Jeans', 'ar' => 'جينز'],
            'description' => ['en' => 'Desc', 'ar' => 'وصف'],
            'price' => 20,
            'quantity' => 4,
            'approval_status' => ProductApprovalStatus::APPROVED,
            'is_active' => true,
            'variants' => [
                ['sku' => 'FIRST', 'price' => 20, 'quantity' => 4, 'is_active' => true],
                ['sku' => 'SECOND', 'is_active' => true],
            ],
        ]);

        $product = Product::with('variants.shopVariants')->findOrFail($resource->id);

        $this->assertSame($vendor->id, (int) $product->vendor_id);
        $this->assertCount(2, $product->variants);
        foreach ($product->variants as $variant) {
            $this->assertCount(1, $variant->shopVariants);
            $this->assertSame($shop->id, $variant->shopVariants->first()->shop_id);
        }
    }

    public function test_store_request_accepts_shop_channel_with_shop_id_only(): void
    {
        $this->seedLanguages();
        $vendor = $this->createVendor();
        $category = $this->createCategory();
        $shop = Shop::create([
            'name' => ['en' => 'Store', 'ar' => 'متجر'],
            'email' => 'store-request@example.com',
            'vendor_id' => $vendor->id,
            'is_active' => true,
        ]);

        $request = StoreRequest::create('/api/admin/products', 'POST', [
            'category_id' => $category->id,
            'sale_channel' => 'shop',
            'shop_id' => $shop->id,
            'name' => ['en' => 'Shop product', 'ar' => 'منتج متجر'],
        ]);
        $request->headers->set('Accept', 'application/json');
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make(Redirector::class));
        $request->validateResolved();

        $this->assertSame($vendor->id, (int) $request->input('vendor_id'));
    }

    private function validateForm(string $class, string $uri, string $method, array $payload, array $routeParameters = []): FormRequest
    {
        /** @var FormRequest $request */
        $request = $class::create($uri, $method, $payload);
        $request->headers->set('Accept', 'application/json');
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make(Redirector::class));

        if ($routeParameters !== []) {
            $route = new Route($method, $uri, []);
            $route->bind($request);
            foreach ($routeParameters as $key => $value) {
                $route->setParameter($key, $value);
            }
            $request->setRouteResolver(fn () => $route);
        }

        $request->validateResolved();

        return $request;
    }

    private function seedLanguages(): void
    {
        Language::factory()->arabic()->create(['is_active' => true]);
        Language::factory()->english()->create(['is_active' => true, 'is_default' => false]);
    }

    private function createCategory(): Category
    {
        return Category::create([
            'name' => ['en' => 'Jeans', 'ar' => 'جينز'],
            'is_active' => true,
            'is_restaurant' => false,
        ]);
    }

    private function createVendor(): Vendor
    {
        return Vendor::create([
            'name' => ['en' => 'Tikmool', 'ar' => 'تيكموول'],
            'owner_name' => 'Owner',
            'owner_phone' => '0500000000',
            'contract_date' => now()->toDateString(),
            'contract_number' => 'CNT-' . str()->uuid(),
            'contract_duration_months' => 12,
            'commission_rate' => 5,
            'is_active' => true,
        ]);
    }
}
