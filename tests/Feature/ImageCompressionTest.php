<?php

namespace Tests\Feature;

use App\Models\Sucursal;
use App\Models\User;
use App\Services\ImageCompressionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageCompressionTest extends TestCase
{
    use RefreshDatabase;
    public function test_compression_service_converts_to_webp(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('foto_grande.jpg', 1600, 1200);

        $result = ImageCompressionService::compressAndStore($file, 'dishes', 800, 75);

        $this->assertNotEmpty($result['path']);
        $this->assertStringEndsWith('.webp', $result['path']);
        $this->assertStringContainsString('sucursal_1/dishes/', $result['path']);
        $this->assertNotEmpty($result['url']);

        Storage::disk('public')->assertExists($result['path']);

        $savedContent = Storage::disk('public')->get($result['path']);
        $this->assertNotEmpty($savedContent);
    }

    public function test_upload_image_as_sucursal_1_stores_under_sucursal_1_folder(): void
    {
        Storage::fake('s3');
        $sucursal = Sucursal::firstOrCreate(['id' => 1], ['nombre' => 'Sucursal 1', 'activa' => true]);
        $user = User::factory()->create(['role' => 'admin', 'sucursal_id' => $sucursal->id, 'must_change_password' => false]);

        $file = UploadedFile::fake()->image('plato.jpg', 400, 400);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/admin/images/upload', [
                'image'  => $file,
                'folder' => 'dishes',
            ]);

        $response->assertStatus(201);
        $path = $response->json('path');
        $this->assertStringStartsWith('sucursal_1/dishes/', $path);
        Storage::disk('s3')->assertExists($path);
    }

    public function test_delete_image_from_another_sucursal_returns_403_and_keeps_file(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('sucursal_2/dishes/x.webp', 'contenido');

        $sucursal = Sucursal::firstOrCreate(['id' => 1], ['nombre' => 'Sucursal 1', 'activa' => true]);
        $user = User::factory()->create(['role' => 'admin', 'sucursal_id' => $sucursal->id, 'must_change_password' => false]);

        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/admin/images/delete', [
                'path' => 'sucursal_2/dishes/x.webp',
            ]);

        $response->assertStatus(403);
        Storage::disk('s3')->assertExists('sucursal_2/dishes/x.webp');
    }

    public function test_delete_old_image_from_another_sucursal_returns_false_and_keeps_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('sucursal_2/logos/logo.webp', 'contenido');

        $sucursal = Sucursal::firstOrCreate(['id' => 1], ['nombre' => 'Sucursal 1', 'activa' => true]);
        $user = User::factory()->create(['role' => 'admin', 'sucursal_id' => $sucursal->id]);
        $this->actingAs($user, 'sanctum');

        $result = ImageCompressionService::deleteOldImage('http://localhost/storage/sucursal_2/logos/logo.webp', 'logos');

        $this->assertFalse($result);
        Storage::disk('public')->assertExists('sucursal_2/logos/logo.webp');
    }
}
