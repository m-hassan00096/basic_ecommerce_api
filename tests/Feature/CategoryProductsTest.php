<?php

namespace Tests\Feature;

use App\Exceptions\CategoryConflict;
use App\Models\Category;
use App\Models\User;
use App\Services\Categories\CategoryUsage;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class CategoryProductsTest extends TestCase
{
    use DatabaseMigrations;

    private const ROOT = '/api/admin/categories/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RoleSeeder::class);
        $staff = User::factory()->create()->assignRole('admin');
        foreach (['update_categories', 'delete_categories'] as $ability) {
            $staff->givePermissionTo(Permission::create(['name' => $ability, 'alias_name' => 'Test '.$ability, 'guard_name' => 'web']));
        }
        $this->actingAs($staff, 'web');

        // Only the test database has this table until the products module is implemented.
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subcategory_id')->constrained('categories')->restrictOnDelete();
            $table->boolean('is_active');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('products');
        parent::tearDown();
    }

    public function test_one_active_product_blocks_hiding_either_level_or_moving_to_an_inactive_parent(): void
    {
        $root = Category::factory()->create();
        $hidden = Category::factory()->inactive()->create();
        $child = Category::factory()->for($root, 'parent')->create();
        $sibling = Category::factory()->for($root, 'parent')->create();
        $productId = DB::table('products')->insertGetId(['subcategory_id' => $child->id, 'is_active' => true]);
        DB::table('products')->insert(['subcategory_id' => $sibling->id, 'is_active' => false]);
        $rootUrl = self::ROOT.$root->id;
        $childUrl = $rootUrl.'/subcategories/'.$child->id;

        foreach ([$rootUrl, $childUrl] as $url) {
            $this->putJson($url, ['name' => 'Rejected', 'isActive' => false])->assertConflict()
                ->assertJsonPath('errors.activeProductsCount', 1)->assertJsonPath('message', __('categories.active_products'));
        }
        $this->putJson($childUrl, ['name' => 'Move', 'parentId' => $hidden->id])->assertConflict();
        $this->assertTrue($root->fresh()->is_active);
        $this->assertTrue($child->fresh()->is_active);
        $this->assertSame($root->id, $child->fresh()->parent_id);
        $this->assertSame($root->name, $root->fresh()->name);
        $this->deleteJson($rootUrl)->assertConflict()->assertJsonPath('errors.productsCount', 2)
            ->assertJsonPath('errors.subcategoriesCount', 2);
        $this->deleteJson($childUrl)->assertConflict()->assertJsonPath('errors.productsCount', 1);
        $this->putJson($rootUrl.'/subcategories/'.$sibling->id, ['name' => 'Allowed', 'isActive' => false])->assertOk();
        $other = Category::factory()->create();
        $this->putJson($childUrl, ['name' => 'Moved', 'parentId' => $other->id])->assertOk();
        $this->assertDatabaseHas('products', ['id' => $productId, 'subcategory_id' => $child->id]);
        $this->putJson(self::ROOT.$other->id, ['name' => 'Blocked', 'isActive' => false])->assertConflict();
        $this->putJson($rootUrl, ['name' => $root->name, 'isActive' => false])->assertOk();
    }

    public function test_inactive_products_permit_deactivation_but_still_prevent_hard_deletion(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->for($root, 'parent')->create();
        $other = Category::factory()->for($root, 'parent')->create();
        DB::table('products')->insert(['subcategory_id' => $child->id, 'is_active' => false]);
        $rootUrl = self::ROOT.$root->id;
        $childUrl = $rootUrl.'/subcategories/'.$child->id;
        $this->putJson($childUrl, ['name' => $child->name, 'isActive' => false])->assertOk();
        $this->putJson($rootUrl, ['name' => $root->name, 'isActive' => false])->assertOk();
        $this->deleteJson($childUrl)->assertConflict()->assertJsonPath('errors.productsCount', 1);
        DB::table('products')->where('subcategory_id', $child->id)->update(['subcategory_id' => $other->id]);
        $this->deleteJson($childUrl)->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $child->id]);
        $this->assertDatabaseHas('products', ['subcategory_id' => $other->id]);
    }

    public function test_products_require_a_matching_pair_and_activation_requires_both_levels_enabled(): void
    {
        $root = Category::factory()->create();
        $other = Category::factory()->inactive()->create();
        $child = Category::factory()->for($root, 'parent')->create();
        $hidden = Category::factory()->for($root, 'parent')->inactive()->create();
        $childOfInactiveRoot = Category::factory()->for($other, 'parent')->create();
        $usage = app(CategoryUsage::class);
        $check = fn (int $rootId, int $childId, bool $active) => DB::transaction(fn () => $usage->lockForProduct($rootId, $childId, $active));
        $this->assertTrue($check($root->id, $child->id, true)->is($child));
        $this->assertTrue($check($root->id, $hidden->id, false)->is($hidden));
        foreach ([[$other, $child], [$root, $root], [$child, $hidden]] as [$parent,$invalid]) {
            try {
                $check($parent->id, $invalid->id, true);
                $this->fail('A product was assigned to an invalid pair.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('subcategoryId', $e->errors());
            }
        }
        foreach ([[$root, $hidden], [$other, $childOfInactiveRoot]] as [$parent,$invalid]) {
            try {
                $check($parent->id, $invalid->id, true);
                $this->fail('An active product was accepted under an inactive branch.');
            } catch (CategoryConflict $e) {
                $this->assertSame(409,$e->getStatusCode());
            }
        }
    }
}
