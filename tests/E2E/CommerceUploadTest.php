<?php

namespace Tests\E2E;

use App\Models\Commerce;
use App\Models\Product;
use App\Models\User;
use App\Services\MediaStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommerceUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_upload_commerce_avatar(): void
    {
        Storage::fake('public');

        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $file = UploadedFile::fake()->image('avatar.jpg', 400, 400);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", [
                'avatar' => $file,
            ]);

        $response->assertOk();

        $commerce->refresh();
        $this->assertNotEmpty($commerce->avatar_dirname);
        $this->assertStringContainsString('/storage/images/', $commerce->avatar_dirname);

        $baseUrl = rtrim((string) config('filesystems.disks.public.url'), '/') . '/';
        $storedRelativePath = str_replace($baseUrl, '', $commerce->avatar_dirname);
        Storage::disk('public')->assertExists($storedRelativePath);
    }

    public function test_owner_can_upload_commerce_cover(): void
    {
        Storage::fake('public');

        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $file = UploadedFile::fake()->image('cover.jpg', 1200, 600);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", [
                'cover' => $file,
            ]);

        $response->assertOk();

        $commerce->refresh();
        $this->assertNotEmpty($commerce->cover_dirname);
        $this->assertStringContainsString('/storage/images/', $commerce->cover_dirname);

        $baseUrl = rtrim((string) config('filesystems.disks.public.url'), '/') . '/';
        $storedRelativePath = str_replace($baseUrl, '', $commerce->cover_dirname);
        Storage::disk('public')->assertExists($storedRelativePath);
    }

    public function test_owner_can_upload_avatar_and_cover_together(): void
    {
        Storage::fake('public');

        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", [
                'avatar' => UploadedFile::fake()->image('avatar.png', 300, 300),
                'cover' => UploadedFile::fake()->image('cover.png', 1000, 500),
            ]);

        $response->assertOk();

        $commerce->refresh();
        $baseUrl = rtrim((string) config('filesystems.disks.public.url'), '/') . '/';
        $this->assertStringContainsString('/storage/images/', $commerce->avatar_dirname);
        $this->assertStringContainsString('/storage/images/', $commerce->cover_dirname);
        Storage::disk('public')->assertExists(str_replace($baseUrl, '', $commerce->avatar_dirname));
        Storage::disk('public')->assertExists(str_replace($baseUrl, '', $commerce->cover_dirname));
    }

    public function test_upload_without_image_returns_422_instead_of_type_error(): void
    {
        Storage::fake('public');

        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", []);

        $response->assertStatus(422)
            ->assertJsonStructure(['error']);
    }

    public function test_non_owner_cannot_upload_commerce_image(): void
    {
        Storage::fake('public');

        $commerce = Commerce::factory()->create();
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", [
                'avatar' => UploadedFile::fake()->image('avatar.jpg', 200, 200),
            ]);

        $response->assertUnauthorized();
    }

    public function test_admin_can_view_and_upload_image_for_any_commerce(): void
    {
        Storage::fake('public');

        $commerce = Commerce::factory()->create();
        $admin = User::factory()->create(['admin' => 1]);

        $showResponse = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/auth/commerces/{$commerce->id}");

        $showResponse->assertOk()
            ->assertJson(['id' => $commerce->id]);

        $uploadResponse = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", [
                'avatar' => UploadedFile::fake()->image('admin-avatar.jpg', 300, 300),
            ]);

        $uploadResponse->assertOk();
    }

    public function test_upload_returns_500_and_preserves_db_when_storage_write_fails(): void
    {
        $commerce = Commerce::factory()->create([
            'cover_dirname' => 'https://api.onion.ar/storage/images/existing.jpg',
        ]);
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $diskMock = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $diskMock->shouldReceive('putFileAs')->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($diskMock);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", [
                'cover' => UploadedFile::fake()->image('cover.jpg', 400, 300),
            ]);

        $response->assertStatus(500);
        $commerce->refresh();
        $this->assertSame('https://api.onion.ar/storage/images/existing.jpg', $commerce->cover_dirname);
    }

    public function test_commerce_upload_uses_r2_disk_url_and_immutable_cache_control(): void
    {
        config([
            'filesystems.media_disk' => 'r2',
            'filesystems.disks.r2.url' => 'https://media.onion.ar',
        ]);

        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $diskMock = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $diskMock->shouldReceive('putFileAs')
            ->once()
            ->withArgs(function ($path, $file, $name, $options) {
                return $path === 'images'
                    && ($options['CacheControl'] ?? null) === MediaStorage::DEFAULT_CACHE_CONTROL;
            })
            ->andReturn('images/r2-test-avatar.jpg');
        Storage::shouldReceive('disk')->with('r2')->andReturn($diskMock);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/upload", [
                'avatar' => UploadedFile::fake()->image('avatar.jpg', 400, 400),
            ]);

        $response->assertOk();
        $commerce->refresh();
        $this->assertSame('https://media.onion.ar/images/r2-test-avatar.jpg', $commerce->avatar_dirname);
    }

    public function test_product_upload_uses_r2_disk_and_sets_immutable_cache_control(): void
    {
        config([
            'filesystems.media_disk' => 'r2',
            'filesystems.disks.r2.url' => 'https://media.onion.ar',
        ]);

        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);
        $product = Product::factory()->create(['commerce_id' => $commerce->id]);

        $diskMock = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $diskMock->shouldReceive('putFileAs')
            ->once()
            ->withArgs(function ($path, $file, $name, $options) {
                return $path === 'images'
                    && ($options['CacheControl'] ?? null) === MediaStorage::DEFAULT_CACHE_CONTROL;
            })
            ->andReturn('images/r2-product-photo.jpg');
        Storage::shouldReceive('disk')->with('r2')->andReturn($diskMock);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/products/{$product->id}/upload", [
                'image' => UploadedFile::fake()->image('burger.jpg', 800, 800),
            ]);

        $response->assertOk();
        $product->refresh();
        $this->assertSame('https://media.onion.ar/images/r2-product-photo.jpg', $product->avatar_dirname);
    }

    public function test_product_upload_returns_500_when_storage_write_fails(): void
    {
        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);
        $product = Product::factory()->create([
            'commerce_id' => $commerce->id,
            'avatar_dirname' => 'https://media.onion.ar/images/existing-product.jpg',
        ]);

        $diskMock = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $diskMock->shouldReceive('putFileAs')->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($diskMock);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/products/{$product->id}/upload", [
                'image' => UploadedFile::fake()->image('burger.jpg', 800, 800),
            ]);

        $response->assertStatus(500);
        $product->refresh();
        $this->assertSame('https://media.onion.ar/images/existing-product.jpg', $product->avatar_dirname);
    }
}
