<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

final class CategoryDirectoryTest extends UserManagementTestCase
{
    private const ROOT = '/api/admin/categories';

    private const STORE = '/api/storefront/categories';

    public function test_root_matches_include_every_child_and_child_matches_include_only_matching_siblings(): void
    {
        $this->signIn(['view_categories']);
        $root = Category::factory()->create(['name' => 'ملابس']);
        $match = Category::factory()->for($root, 'parent')->create(['name' => 'قمصان صيف']);
        Category::factory()->for($root, 'parent')->inactive()->create(['name' => 'قمصان شتاء']);
        Category::factory()->for($root, 'parent')->create(['name' => 'بناطيل']);
        Category::factory()->create(['name' => 'قسم آخر']);
        $search = self::ROOT.'?filter[search]=';
        $this->getJson($search.urlencode('قمصان'))->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $root->id)->assertJsonCount(2, 'data.0.subcategories')
            ->assertJsonPath('data.0.subcategories.0.id', $match->id);
        $this->getJson($search.urlencode('ملابس'))->assertOk()->assertJsonCount(3, 'data.0.subcategories');
        $this->getJson($search.'%25')->assertJsonCount(0, 'data');
        $this->getJson($search.'nothing')->assertJsonPath('meta.total', 0);
        $this->getJson(self::STORE.'?filter[search]='.urlencode('شتاء'))->assertJsonCount(0, 'data');
    }

    public function test_pagination_counts_roots_once_and_does_not_query_each_child_collection_individually(): void
    {
        $this->signIn(['view_categories']);
        Category::factory()->count(23)->has(Category::factory()->count(2), 'subcategories')->create();
        $this->getJson(self::ROOT.'?perPage=101&sort=name')->assertJsonValidationErrors(['sort', 'perPage']);
        $this->getJson(self::ROOT.'?filter[other]=1')->assertJsonValidationErrors('filter');
        $this->getJson(self::ROOT.'?page=2')->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 23);
        DB::enableQueryLog();
        $url = self::ROOT.'?filter[search]=catEGoRy';
        $this->getJson($url.'&perPage=1')->assertJsonPath('meta.total', 23)->assertJsonCount(2, 'data.0.subcategories');
        $small = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->getJson($url)->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 23);
        $this->assertLessThanOrEqual($small, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_storefront_hides_the_branch_and_restores_only_previously_enabled_children(): void
    {
        $root = Category::factory()->create(['name' => 'ملابس', 'slug' => 'ملابس']);
        $active = Category::factory()->for($root, 'parent')->create(['name' => 'Summer', 'slug' => 'summer']);
        $hidden = Category::factory()->for($root, 'parent')->inactive()->create(['slug' => 'winter']);
        $this->getJson(self::STORE.'/'.rawurlencode($root->slug))->assertOk()->assertJsonCount(1, 'data.subcategories');
        $this->getJson(self::STORE.'/winter')->assertNotFound();
        $this->getJson(self::STORE.'/summer')->assertOk();
        $this->signIn(['update_categories']);
        $admin = self::ROOT.'/'.$root->id;
        $this->putJson($admin, ['name' => 'ملابس', 'isActive' => false])->assertOk();
        $this->getJson(self::STORE)->assertJsonCount(0, 'data');
        $this->getJson(self::STORE.'?filter[search]=summer')->assertJsonCount(0, 'data');
        $this->getJson(self::STORE.'/summer')->assertNotFound();
        $this->getJson(self::STORE.'/'.rawurlencode($root->slug))->assertNotFound();
        $this->assertTrue($active->fresh()->is_active);
        $this->assertFalse($hidden->fresh()->is_active);
        $this->putJson($admin, ['name' => 'ملابس', 'isActive' => true])->assertOk();
        $this->getJson(self::STORE)->assertJsonCount(1,'data.0.subcategories')->assertJsonPath('data.0.subcategories.0.id',$active->id);
    }
}
