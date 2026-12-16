<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class UserAvatarTest extends UserManagementTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABAQAAAAA3bvkkAAAACklEQVQI12NoAAAAggCB3UNq9AAAAABJRU5ErkJggg==';

    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';

    private const WEBP = 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAgA0JaQAA3AA/vuUAAA=';

    private const GIF = 'R0lGODlhAQABAPAAAP///wAAACH5BAAAAAAALAAAAAABAAEAAAICRAEAOw==';

    private const LIMIT = 5120 * 1024;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->signIn(['create_users', 'assign_user_roles', 'update_users', 'view_users']);
    }

    #[TestWith(['png', self::PNG])]
    #[TestWith(['jpg', self::JPEG])]
    #[TestWith(['jpeg', self::JPEG])]
    #[TestWith(['webp', self::WEBP])]
    public function test_allowed_avatars_are_accepted_at_five_megabytes(string $extension, string $image): void
    {
        $file = $this->upload("source.$extension", base64_decode($image), self::LIMIT);
        $created = $this->post(self::USERS, ['avatar' => $file] + $this->creation(), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonMissingPath('data.avatar');
        $staff = User::findOrFail($created->json('data.id'));
        $this->assertStringStartsWith('avatars/', $staff->avatar);
        $this->assertStringNotContainsString('source', $staff->avatar);
        Storage::disk('public')->assertExists($staff->avatar);
        $this->assertSame(self::LIMIT, Storage::disk('public')->size($staff->avatar));
        $this->getJson(self::USERS.'/'.$staff->id)->assertJsonPath('data.avatarUrl', Storage::disk('public')->url($staff->avatar));
    }

    public function test_invalid_content_disguised_files_and_oversize_images_are_rejected(): void
    {
        foreach ([
            $this->upload('large.png', base64_decode(self::PNG), self::LIMIT + 1),
            $this->upload('text.png', 'invalid'),
            $this->upload('disguised.jpg', base64_decode(self::GIF)),
            $this->upload('source.svg', '<svg></svg>'),
            $this->upload('source.gif', base64_decode(self::GIF)),
            $this->upload('source.txt', base64_decode(self::PNG)),
        ] as $avatar) {
            $this->post(self::USERS, compact('avatar') + $this->creation(), ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('avatar');
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_omission_preserves_the_path_and_multipart_put_replaces_it(): void
    {
        $target = $this->withAvatar();
        $url = self::USERS.'/'.$target->id;
        $this->putJson($url, $this->form($target))->assertOk();
        $this->assertSame($target->avatar, $target->fresh()->avatar);

        $this->post($url, [
            '_method' => 'PUT', 'avatar' => $this->upload('upload.webp', base64_decode(self::WEBP)),
        ] + $this->form($target), ['Accept' => 'application/json'])->assertOk();
        $current = $target->fresh()->avatar;
        $this->assertNotSame($current, $target->avatar);
        Storage::disk('public')->assertMissing($target->avatar)->assertExists($current);
    }

    public function test_replacement_failure_keeps_the_old_file_and_discards_the_new_upload(): void
    {
        $target = $this->withAvatar();
        User::updated(function (): void {
            throw new RuntimeException('Simulated database failure');
        });
        $this->post(self::USERS.'/'.$target->id, [
            '_method' => 'PUT', 'avatar' => $this->upload('new.jpg', base64_decode(self::JPEG)),
        ] + $this->form($target), ['Accept' => 'application/json'])->assertServerError();

        $this->assertSame($target->avatar, $target->fresh()->avatar);
        $this->assertSame([$target->avatar], Storage::disk('public')->allFiles());
    }

    public function test_failed_role_assignment_rolls_back_the_new_account_and_avatar(): void
    {
        $attempted = false;
        DB::listen(function (QueryExecuted $query) use (&$attempted): void {
            if (str_starts_with(strtolower($query->sql), 'insert') && str_contains($query->sql, 'model_has_roles')) {
                $attempted = true;
                throw new RuntimeException('Simulated role assignment failure');
            }
        });

        $this->post(self::USERS, [
            'avatar' => $this->upload('new.png', base64_decode(self::PNG)),
        ] + $this->creation(), ['Accept' => 'application/json'])->assertServerError();
        $this->assertTrue($attempted);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('model_has_roles', 1);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    private function withAvatar(): User
    {
        Storage::disk('public')->put('avatars/old.png', base64_decode(self::PNG));

        return User::factory()->create(['avatar' => 'avatars/old.png'])->assignRole('employee');
    }

    private function upload(string $name, string $bytes, int $size = 0): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, str_pad($bytes, $size, "\0"));
        $this->beforeApplicationDestroyed(fn () => unlink($path));

        return new UploadedFile($path, $name, test: true);
    }
}
