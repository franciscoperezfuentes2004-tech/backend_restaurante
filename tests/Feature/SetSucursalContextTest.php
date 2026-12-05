<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SetSucursalContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sucursal::firstOrCreate(['id' => 1], [
            'nombre' => 'Sucursal Centro',
            'slug'   => 'sucursal-centro',
            'activa' => true,
        ]);

        Sucursal::firstOrCreate(['id' => 2], [
            'nombre' => 'Sucursal Norte',
            'slug'   => 'sucursal-norte',
            'activa' => true,
        ]);
    }

    public function test_gerente_sucursal_1_con_header_2_no_ve_registros_de_sucursal_2(): void
    {
        $cat1 = Category::create([
            'name'        => 'Cat Sucursal 1',
            'slug'        => 'cat-sucursal-1',
            'active'      => true,
            'is_active'   => true,
            'sucursal_id' => 1,
        ]);

        $cat2 = Category::create([
            'name'        => 'Cat Sucursal 2',
            'slug'        => 'cat-sucursal-2',
            'active'      => true,
            'is_active'   => true,
            'sucursal_id' => 2,
        ]);

        $gerente = User::factory()->create([
            'role'        => 'gerente',
            'sucursal_id' => 1,
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($msg, $ctx) => str_contains($msg, 'Intento de cambio de sucursal')
                && $ctx['user_id'] === $gerente->id
                && $ctx['own'] === 1
                && $ctx['requested'] === 2);

        Sanctum::actingAs($gerente);

        $response = $this->withHeaders(['X-Sucursal-ID' => '2'])
            ->getJson('/api/admin/categories');

        $response->assertOk();
        $response->assertJsonFragment(['id' => $cat1->id]);
        $response->assertJsonMissing(['id' => $cat2->id]);
    }

    public function test_super_admin_con_header_2_si_ve_registros_de_sucursal_2(): void
    {
        $cat1 = Category::create([
            'name'        => 'Cat Sucursal 1',
            'slug'        => 'cat-sucursal-1-sa',
            'active'      => true,
            'is_active'   => true,
            'sucursal_id' => 1,
        ]);

        $cat2 = Category::create([
            'name'        => 'Cat Sucursal 2',
            'slug'        => 'cat-sucursal-2-sa',
            'active'      => true,
            'is_active'   => true,
            'sucursal_id' => 2,
        ]);

        $superAdmin = User::factory()->create([
            'role'        => 'super_admin',
            'sucursal_id' => 1,
        ]);

        Sanctum::actingAs($superAdmin);

        $response = $this->withHeaders(['X-Sucursal-ID' => '2'])
            ->getJson('/api/admin/categories');

        $response->assertOk();
        $response->assertJsonFragment(['id' => $cat2->id]);
        $response->assertJsonMissing(['id' => $cat1->id]);
    }

    public function test_peticion_publica_con_header_2_resuelve_contexto_2(): void
    {
        $cat2 = Category::create([
            'name'        => 'Cat Publica 2',
            'slug'        => 'cat-publica-2',
            'active'      => true,
            'is_active'   => true,
            'sucursal_id' => 2,
        ]);

        $response = $this->withHeaders(['X-Sucursal-ID' => '2'])
            ->getJson('/api/categories');

        $response->assertOk();
        $this->assertSame(2, app('current_sucursal_id'));
        $response->assertJsonFragment(['id' => $cat2->id]);
    }
}
