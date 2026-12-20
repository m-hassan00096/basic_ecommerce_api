<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

final class CategoryManagementTest extends UserManagementTestCase
{
    private const ROOT = '/api/admin/categories';

    public function test_management_requires_a_staff_session_and_the_operation_permission(): void
    {
        $parent = Category::factory()->create();
        $url = self::ROOT.'/'.$parent->id;
        $this->getJson(self::ROOT)->assertUnauthorized();
        $this->signIn();
        $this->getJson(self::ROOT)->assertForbidden();
        $this->signIn(['view_categories']);
        $this->getJson($url)->assertOk();
        $this->postJson(self::ROOT, ['name' => 'New'])->assertForbidden();
        $this->postJson($url.'/subcategories', ['name' => 'Child'])->assertForbidden();
        $this->putJson($url, ['name' => 'New'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_nested_create_returns_arabic_slugs_and_updating_root_leaves_children_intact(): void
    {
        $this->signIn(['view_categories', 'create_categories', 'update_categories']);
        $created = $this->postJson(self::ROOT, [
            'name' => 'ملابس رجالي', 'description' => 'صيفي',
            'subcategories' => [['name' => 'قمصان'], ['name' => 'بناطيل', 'isActive' => false]],
        ])->assertCreated()->assertJsonPath('data.slug', 'ملابس-رجالي')->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.subcategories.1.isActive', false)->assertJsonCount(2, 'data.subcategories')
            ->assertJsonMissingPath('data.image')->assertJsonMissingPath('data.parent_id')->json('data');
        $this->assertSame($created['id'], $created['subcategories'][0]['parentId']);
        $url = self::ROOT.'/'.$created['id'];
        $this->putJson($url, ['name' => 'New', 'subcategories' => []])->assertJsonValidationErrors('subcategories');
        $this->putJson($url, ['name' => 'New', 'parentId' => 1, 'slug' => 'injected', 'sortOrder' => 2])->assertJsonValidationErrors(['parentId', 'slug', 'sortOrder']);
        $this->patchJson($url, ['name' => 'New'])->assertStatus(405);
        $this->putJson($url, ['name' => 'ملابس', 'isActive' => false])->assertOk()->assertJsonPath('data.slug', 'ملابس-رجالي');
        $this->getJson($url)->assertJsonPath('data.name', 'ملابس')->assertJsonPath('data.subcategories', $created['subcategories']);
        $this->assertDatabaseCount('categories', 3);
    }

    public function test_rejects_invalid_batches_and_duplicate_names_within_the_same_level(): void
    {
        $this->signIn(['create_categories']);
        $this->postJson(self::ROOT, ['name' => 'Shoes', 'subcategories' => [['name' => 'Shoes'], ['name' => ' shoes ']]])
            ->assertUnprocessable()->assertJsonValidationErrors('subcategories.1.name');
        $this->postJson(self::ROOT, ['name' => 'Root', 'subcategories' => [['name' => 'A'], ['name' => '', 'isActive' => 'yes']]])
            ->assertJsonValidationErrors(['subcategories.1.name', 'subcategories.1.isActive']);
        $this->postJson(self::ROOT, ['name' => 'Root', 'subcategories' => [['name' => 'A', 'subcategories' => []]]])
            ->assertJsonValidationErrors('subcategories.0');
        $this->assertDatabaseCount('categories', 0);
        $first = $this->postJson(self::ROOT, ['name' => 'Men', 'subcategories' => [['name' => 'Shirts']]])->assertCreated()->json('data');
        $this->postJson(self::ROOT, ['name' => ' men '])->assertJsonValidationErrors('name');
        $this->postJson(self::ROOT.'/'.$first['id'].'/subcategories', ['name' => 'SHIRTS'])->assertJsonValidationErrors('name');
        $this->postJson(self::ROOT, ['name' => 'Women', 'subcategories' => [['name' => 'Shirts']]])->assertCreated()
            ->assertJsonPath('data.subcategories.0.slug', 'shirts-2');
        $this->assertDatabaseCount('categories', 4);
    }

    public function test_a_competing_slug_does_not_reject_a_valid_name_in_a_different_branch(): void
    {
        $this->signIn(['create_categories']);
        [$first,$second] = Category::factory()->count(2)->create();
        Category::creating(function (Category $row) use ($first): void {
            if ($row->slug === 'shared') {
                DB::table('categories')->insert(['name' => 'Shared', 'parent_id' => $first->id, 'slug' => 'shared']);
            }
        });
        $this->postJson(self::ROOT.'/'.$second->id.'/subcategories', ['name' => 'Shared'])
            ->assertCreated()->assertJsonPath('data.slug', 'shared-2');
        $this->assertSame('shared', $first->subcategories()->sole()->slug);
        $this->assertSame('shared-2', $second->subcategories()->sole()->slug);
    }

    public function test_subcategory_crud_is_scoped_to_one_root_and_move_preserves_identity(): void
    {
        $this->signIn(['view_categories', 'create_categories', 'update_categories', 'delete_categories']);
        [$one,$two] = Category::factory()->count(2)->create();
        $source = self::ROOT.'/'.$one->id.'/subcategories';
        $destination = self::ROOT.'/'.$two->id.'/subcategories';
        $id = $this->postJson($source, ['name' => 'Boots'])->assertCreated()->assertJsonPath('data.parentId', $one->id)->json('data.id');
        $this->getJson($source.'/'.$id)->assertOk()->assertJsonPath('data.slug', 'boots');
        $this->getJson($source.'?filter[search]=oot')->assertJsonPath('meta.total', 1);
        $this->getJson($destination.'/'.$id)->assertNotFound();
        $this->putJson($destination.'/'.$id, ['name' => 'Foreign'])->assertNotFound();
        $this->deleteJson($destination.'/'.$id)->assertNotFound();
        $this->getJson(self::ROOT.'/'.$id)->assertNotFound();
        $this->postJson(self::ROOT.'/'.$id.'/subcategories', ['name' => 'Third level'])->assertNotFound();
        $this->putJson($source.'/'.$id, ['name' => 'Foreign', 'parentId' => $id])->assertJsonValidationErrors('parentId');
        $this->patchJson($source.'/'.$id, ['name' => 'Patch'])->assertStatus(405);
        $this->putJson($source.'/'.$id, ['name' => 'Hiking', 'parentId' => $two->id])->assertOk()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.slug', 'boots')->assertJsonPath('data.parentId', $two->id);
        $this->getJson($source.'/'.$id)->assertNotFound();
        $this->getJson($destination)->assertJsonPath('data.0.name', 'Hiking');
        $this->deleteJson($destination.'/'.$id)->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $id]);
    }

    public function test_move_cannot_overwrite_an_existing_sibling_and_inactive_children_block_deletion(): void
    {
        $this->signIn(['update_categories', 'delete_categories']);
        [$one,$two] = Category::factory()->count(2)->create();
        $child = Category::factory()->for($one, 'parent')->inactive()->create(['name' => 'Boots']);
        Category::factory()->for($two, 'parent')->create(['name' => 'Boots']);
        $url = self::ROOT.'/'.$one->id;
        $this->putJson($url.'/subcategories/'.$child->id, ['parentId' => $two->id, 'name' => 'Boots'])->assertJsonValidationErrors('name');
        $this->deleteJson($url)->assertConflict()->assertJsonPath('errors.subcategoriesCount', 1)->assertJsonPath('errors.productsCount', 0);
        $this->assertSame($one->id, $child->fresh()->parent_id);
        $this->deleteJson($url.'/subcategories/'.$child->id)->assertNoContent();
        $this->deleteJson($url)->assertNoContent();
        $this->assertDatabaseMissing('categories',['id' => $one->id]);
    }
}
