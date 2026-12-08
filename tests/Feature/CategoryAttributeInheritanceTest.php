<?php

namespace Tests\Feature;

use App\Http\Requests\Admin\Category\CategoryAttribute\StoreRequest;
use App\Models\Category;
use App\Models\CategoryAttribute;
use App\Models\Language;
use App\Services\Admin\CategoryAttributeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Redirector;
use Tests\TestCase;

class CategoryAttributeInheritanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_request_allows_subcategory_category_id(): void
    {
        $this->seedLanguages();
        $root = $this->createCategory('Food');
        $child = $this->createCategory('Clothes', $root);

        $request = $this->storeRequest([
            'category_id' => $child->id,
            'name' => ['en' => 'Size', 'ar' => 'مقاس'],
            'type' => 'square',
            'values' => [[
                'name' => ['en' => 'M', 'ar' => 'وسط'],
            ]],
        ]);

        $request->validateResolved();

        $this->assertSame($child->id, (int) $request->validated()['category_id']);
    }

    public function test_for_category_tree_is_cumulative_along_ancestor_chain(): void
    {
        $root = $this->createCategory('Food');
        $clothes = $this->createCategory('Clothes', $root);
        $tee = $this->createCategory('T-shirt', $clothes);
        $electronics = $this->createCategory('Electronics', $root);

        $weight = CategoryAttribute::create([
            'category_id' => $root->id,
            'name' => ['en' => 'Weight', 'ar' => 'وزن'],
            'type' => 'square',
            'is_active' => true,
        ]);
        $size = CategoryAttribute::create([
            'category_id' => $clothes->id,
            'name' => ['en' => 'Size', 'ar' => 'مقاس'],
            'type' => 'square',
            'is_active' => true,
        ]);
        CategoryAttribute::create([
            'category_id' => $electronics->id,
            'name' => ['en' => 'Storage', 'ar' => 'تخزين'],
            'type' => 'square',
            'is_active' => true,
        ]);

        $teeIds = CategoryAttribute::query()
            ->forCategoryTree($tee->id)
            ->pluck('id')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            collect([$weight->id, $size->id])->sort()->values()->all(),
            $teeIds
        );

        $electronicsIds = CategoryAttribute::query()
            ->forCategoryTree($electronics->id)
            ->pluck('id')
            ->all();

        $this->assertContains($weight->id, $electronicsIds);
        $this->assertNotContains($size->id, $electronicsIds);

        $rootIds = CategoryAttribute::query()
            ->forCategoryTree($root->id)
            ->pluck('id')
            ->all();

        $this->assertContains($weight->id, $rootIds);
        $this->assertNotContains($size->id, $rootIds);

        $storageId = CategoryAttribute::query()
            ->where('category_id', $electronics->id)
            ->value('id');
        $this->assertNotContains($storageId, $rootIds);

        $clothesIds = CategoryAttribute::query()
            ->forCategoryTree($clothes->id)
            ->pluck('id')
            ->all();

        $this->assertContains($weight->id, $clothesIds);
        $this->assertContains($size->id, $clothesIds);
        $this->assertNotContains($storageId, $clothesIds);
    }

    public function test_admin_list_filter_and_user_attributes_use_cumulative_set(): void
    {
        $root = $this->createCategory('Food');
        $clothes = $this->createCategory('Clothes', $root);
        $tee = $this->createCategory('T-shirt', $clothes);

        CategoryAttribute::create([
            'category_id' => $root->id,
            'name' => ['en' => 'Weight', 'ar' => 'وزن'],
            'type' => 'square',
            'is_active' => true,
        ]);
        CategoryAttribute::create([
            'category_id' => $clothes->id,
            'name' => ['en' => 'Color', 'ar' => 'لون'],
            'type' => 'color',
            'is_active' => true,
        ]);

        $admin = app(CategoryAttributeService::class)->getAll(
            ['category_id' => $tee->id],
            ['per_page' => 50]
        );

        $this->assertSame(2, (int) $admin['pagination']['total']);

        $response = $this->getJson("/api/user/categories/{$tee->id}/attributes");
        $response->assertOk();

        $payload = $response->json('data');
        $this->assertIsArray($payload);
        $this->assertCount(2, $payload);

        $ids = collect($payload)->pluck('id')->all();
        $this->assertCount(2, $ids);

        foreach ($payload as $attr) {
            $this->assertSame($root->id, (int) $attr['root_category_id']);
        }
    }

    public function test_create_attribute_on_subcategory_persists_there(): void
    {
        $root = $this->createCategory('Food');
        $child = $this->createCategory('Clothes', $root);

        $resource = app(CategoryAttributeService::class)->create([
            'category_id' => $child->id,
            'name' => ['en' => 'Size', 'ar' => 'مقاس'],
            'type' => 'square',
            'is_active' => true,
            'values' => [[
                'name' => ['en' => 'L', 'ar' => 'كبير'],
            ]],
        ]);

        $attribute = $resource->resource->fresh();
        $this->assertSame($child->id, (int) $attribute->category_id);

        $resolved = (new \App\Http\Resources\Admin\Category\CategoryAttribute\OneResource($attribute))->resolve();
        $this->assertSame($child->id, (int) $resolved['category_id']);
        $this->assertSame($root->id, (int) $resolved['root_category_id']);
    }

    private function storeRequest(array $payload): StoreRequest
    {
        $request = StoreRequest::create('/api/admin/category-attributes', 'POST', $payload);
        $request->setContainer(app());
        $request->setRedirector(app(Redirector::class));

        return $request;
    }

    private function createCategory(string $name, ?Category $parent = null): Category
    {
        return Category::create([
            'name' => ['en' => $name, 'ar' => $name],
            'parent_id' => $parent?->id,
            'is_active' => true,
            'is_restaurant' => false,
        ]);
    }

    private function seedLanguages(): void
    {
        Language::factory()->arabic()->create(['is_active' => true]);
        Language::factory()->english()->create(['is_active' => true, 'is_default' => false]);
    }
}
