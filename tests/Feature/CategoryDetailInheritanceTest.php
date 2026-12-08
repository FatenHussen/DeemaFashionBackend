<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryDetail;
use App\Services\Admin\CategoryDetailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryDetailInheritanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_details_follow_the_same_tree_as_attributes(): void
    {
        $root = $this->createCategory('Food');
        $clothes = $this->createCategory('Clothes', $root);
        $tee = $this->createCategory('T-shirt', $clothes);
        $electronics = $this->createCategory('Electronics', $root);

        $length = $this->createDetail($root, 'Length', 'الطول');
        $material = $this->createDetail($clothes, 'Material', 'الخامة');
        $warranty = $this->createDetail($electronics, 'Warranty', 'الضمان');

        $teeIds = CategoryDetail::query()->forCategoryTree($tee->id)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$length->id, $material->id], $teeIds);

        $rootIds = CategoryDetail::query()->forCategoryTree($root->id)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$length->id, $material->id, $warranty->id], $rootIds);

        $electronicsIds = CategoryDetail::query()->forCategoryTree($electronics->id)->pluck('id')->all();
        $this->assertContains($length->id, $electronicsIds);
        $this->assertContains($warranty->id, $electronicsIds);
        $this->assertNotContains($material->id, $electronicsIds);

        $admin = app(CategoryDetailService::class)->getAll(
            ['category_id' => $tee->id],
            ['per_page' => 50]
        );

        $this->assertSame(2, (int) $admin['pagination']['total']);
    }

    private function createDetail(Category $category, string $en, string $ar): CategoryDetail
    {
        return CategoryDetail::create([
            'category_id' => $category->id,
            'name' => ['en' => $en, 'ar' => $ar],
            'is_active' => true,
        ]);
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
}
