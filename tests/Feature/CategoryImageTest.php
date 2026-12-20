<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class CategoryImageTest extends UserManagementTestCase
{
    private const ROOT = '/api/admin/categories';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->signIn(['create_categories', 'update_categories', 'delete_categories']);
    }

    private function image(string $name = 'test.png', int $bytes = 100): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, str_pad(base64_decode(self::PNG), $bytes, "\0"));
    }

    public function test_optional_images_can_be_uploaded_replaced_and_removed_independently(): void
    {
        $headers = ['Accept' => 'application/json'];
        $data = $this->post(self::ROOT, [
            'name' => 'First', 'image' => $this->image('root.png', 5120 * 1024),
            'subcategories' => [['name' => 'Second', 'image' => $this->image()]],
        ], $headers)->assertCreated()->json('data');
        $root = Category::findOrFail($data['id']);
        $child = $root->subcategories()->sole();
        $disk = Storage::disk('public');
        $disk->assertExists([$root->image, $child->image]);
        $this->assertSame($disk->url($root->image), $data['imageUrl']);
        $this->assertSame($disk->url($child->image), $data['subcategories'][0]['imageUrl']);
        $url = self::ROOT.'/'.$root->id;
        $this->putJson($url, ['name' => 'Keep image'])->assertOk();
        $disk->assertExists($root->image);
        $this->post($url, ['_method' => 'PUT', 'name' => 'Replaced', 'image' => $this->image()], $headers)->assertOk();
        $disk->assertMissing($root->image)->assertExists($root->fresh()->image);
        $this->putJson($url, ['name' => 'Removed', 'image' => null])->assertOk()->assertJsonPath('data.imageUrl', null);
        $disk->assertExists($child->image);
        $this->deleteJson($url.'/subcategories/'.$child->id)->assertNoContent();
        $this->assertSame([], $disk->allFiles('categories'));
    }

    public function test_oversize_files_disguised_images_and_non_images_are_rejected(): void
    {
        $this->post(self::ROOT, [
            'name' => 'Example', 'image' => $this->image('bad.png', 5120 * 1024 + 1),
            'subcategories' => [
                ['name' => 'Hidden', 'image' => $this->image('bad.php')],
                ['name' => 'Fake', 'image' => UploadedFile::fake()->createWithContent('bad.jpg', 'invalid')],
            ],
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors(['image', 'subcategories.0.image', 'subcategories.1.image']);
        $this->assertDatabaseCount('categories', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('categories'));
    }

    public function test_a_failure_on_the_last_child_rolls_back_the_parent_siblings_and_all_uploads(): void
    {
        Category::creating(function (Category $row): void {
            if ($row->name === 'Last') {
                throw new RuntimeException('Simulated child failure');
            }
        });
        $this->post(self::ROOT, [
            'name' => 'Parent', 'image' => $this->image(),
            'subcategories' => [['name' => 'First', 'image' => $this->image()], ['name' => 'Last', 'image' => $this->image()]],
        ], ['Accept' => 'application/json'])->assertServerError()->assertDontSee('Simulated');
        $this->assertDatabaseCount('categories', 0);
        $this->assertSame([],Storage::disk('public')->allFiles('categories'));
    }
}
