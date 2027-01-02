<?php

namespace Tests\E2E;

use App\Models\Commerce;
use App\Models\Product;
use App\Models\Rubro;
use App\Models\Subrubro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryOrderTest extends TestCase
{
    use RefreshDatabase;

    private function seedCommerceWithCategories(string $slug): array
    {
        $commerce = Commerce::factory()->create(['name' => $slug, 'fullname' => ucfirst($slug)]);
        $owner = User::factory()->create();
        $commerce->users()->attach($owner->id);

        $cocina = Rubro::factory()->create(['name' => "Cocina {$slug}", 'link_name' => "cocina-{$slug}"]);
        $bebidas = Rubro::factory()->create(['name' => "Bebidas {$slug}", 'link_name' => "bebidas-{$slug}"]);

        $entradas = Subrubro::factory()->create(['rubro_id' => $cocina->id, 'name' => "Entradas {$slug}", 'sort' => 1, 'is_general' => false]);
        $burgers = Subrubro::factory()->create(['rubro_id' => $cocina->id, 'name' => "Burgers {$slug}", 'sort' => 2, 'is_general' => false]);
        $postres = Subrubro::factory()->create(['rubro_id' => $cocina->id, 'name' => "Postres {$slug}", 'sort' => 3, 'is_general' => false]);
        $cervezas = Subrubro::factory()->create(['rubro_id' => $bebidas->id, 'name' => "Cervezas {$slug}", 'sort' => 1, 'is_general' => false]);

        $commerce->rubros()->attach($cocina->id, ['sort' => 1, 'highlighted' => 0]);
        $commerce->rubros()->attach($bebidas->id, ['sort' => 2, 'highlighted' => 0]);

        $commerce->subrubros()->attach([
            $entradas->id => ['slideable' => 0],
            $burgers->id => ['slideable' => 1],
            $postres->id => ['slideable' => 0],
            $cervezas->id => ['slideable' => 0],
        ]);

        Product::factory()->create(['commerce_id' => $commerce->id, 'subrubro_id' => $entradas->id, 'code' => 101]);
        Product::factory()->create(['commerce_id' => $commerce->id, 'subrubro_id' => $burgers->id, 'code' => 102]);
        Product::factory()->create(['commerce_id' => $commerce->id, 'subrubro_id' => $burgers->id, 'code' => 103]);
        Product::factory()->create(['commerce_id' => $commerce->id, 'subrubro_id' => $postres->id, 'code' => 104]);
        Product::factory()->create(['commerce_id' => $commerce->id, 'subrubro_id' => $cervezas->id, 'code' => 105]);

        return compact('commerce', 'owner', 'cocina', 'bebidas', 'entradas', 'burgers', 'postres', 'cervezas');
    }

    public function test_owner_can_list_and_reorder_categories_and_subcategories_reflected_on_public_menu(): void
    {
        $data = $this->seedCommerceWithCategories('marlon-test');
        $commerce = $data['commerce'];
        $owner = $data['owner'];

        $initial = $this->actingAs($owner, 'sanctum')
            ->getJson("/api/auth/commerces/{$commerce->id}/categories");

        $initial->assertOk();
        $this->assertSame(
            [$data['cocina']->id, $data['bebidas']->id],
            array_column($initial->json('rubros'), 'id')
        );
        $this->assertSame(
            [$data['entradas']->id, $data['burgers']->id, $data['postres']->id],
            array_column($initial->json('rubros.0.subrubros'), 'id')
        );

        // Reorder: Bebidas first, Cocina second; inside Cocina: Postres -> Burgers -> Entradas
        $update = $this->actingAs($owner, 'sanctum')
            ->putJson("/api/auth/commerces/{$commerce->id}/categories/order", [
                'rubros' => [
                    [
                        'id' => $data['bebidas']->id,
                        'sort' => 0,
                        'subrubros' => [
                            ['id' => $data['cervezas']->id, 'sort' => 0],
                        ],
                    ],
                    [
                        'id' => $data['cocina']->id,
                        'sort' => 1,
                        'subrubros' => [
                            ['id' => $data['postres']->id, 'sort' => 0],
                            ['id' => $data['burgers']->id, 'sort' => 1],
                            ['id' => $data['entradas']->id, 'sort' => 2],
                        ],
                    ],
                ],
            ]);

        $update->assertOk();
        $this->assertSame(
            [$data['bebidas']->id, $data['cocina']->id],
            array_column($update->json('rubros'), 'id')
        );
        $this->assertSame(
            [$data['postres']->id, $data['burgers']->id, $data['entradas']->id],
            array_column($update->json('rubros.1.subrubros'), 'id')
        );

        // Verify the public storefront API (guest route) returns the exact new order
        $this->app['auth']->forgetGuards();
        $publicMenu = $this->getJson("/api/{$commerce->name}");
        $publicMenu->assertOk();
        $this->assertSame(
            [$data['bebidas']->id, $data['cocina']->id],
            array_column($publicMenu->json('rubros'), 'id')
        );
        $this->assertSame(
            [$data['postres']->id, $data['burgers']->id, $data['entradas']->id],
            array_column($publicMenu->json('rubros.1.subrubros'), 'id')
        );
    }

    public function test_subcategory_sorting_is_strictly_isolated_per_commerce(): void
    {
        $commerceA = Commerce::factory()->create(['name' => 'resto-a']);
        $commerceB = Commerce::factory()->create(['name' => 'resto-b']);
        $ownerA = User::factory()->create();
        $commerceA->users()->attach($ownerA->id);

        // Shared rubro + shared subrubros across two different commerces
        $bebidas = Rubro::factory()->create(['name' => 'Bebidas Shared', 'link_name' => 'bebidas-shared']);
        $sinAlcohol = Subrubro::factory()->create(['rubro_id' => $bebidas->id, 'name' => 'Sin Alcohol Shared', 'sort' => 1, 'is_general' => false]);
        $cerveza = Subrubro::factory()->create(['rubro_id' => $bebidas->id, 'name' => 'Cerveza Shared', 'sort' => 2, 'is_general' => false]);

        foreach ([$commerceA, $commerceB] as $c) {
            $c->rubros()->attach($bebidas->id, ['sort' => 1, 'highlighted' => 0]);
            $c->subrubros()->attach([
                $sinAlcohol->id => ['slideable' => 0],
                $cerveza->id => ['slideable' => 0],
            ]);
            Product::factory()->create(['commerce_id' => $c->id, 'subrubro_id' => $sinAlcohol->id, 'code' => 201]);
            Product::factory()->create(['commerce_id' => $c->id, 'subrubro_id' => $cerveza->id, 'code' => 202]);
        }

        // Commerce A flips Cerveza ahead of Sin Alcohol
        $this->actingAs($ownerA, 'sanctum')
            ->putJson("/api/auth/commerces/{$commerceA->id}/categories/order", [
                'rubros' => [
                    [
                        'id' => $bebidas->id,
                        'sort' => 0,
                        'subrubros' => [
                            ['id' => $cerveza->id, 'sort' => 0],
                            ['id' => $sinAlcohol->id, 'sort' => 1],
                        ],
                    ],
                ],
            ])
            ->assertOk();

        // Commerce A gets Cerveza -> Sin Alcohol
        $this->app['auth']->forgetGuards();
        $menuA = $this->getJson('/api/resto-a')->assertOk();
        $this->assertSame([$cerveza->id, $sinAlcohol->id], array_column($menuA->json('rubros.0.subrubros'), 'id'));

        // Commerce B keeps original Sin Alcohol -> Cerveza untouched!
        $menuB = $this->getJson('/api/resto-b')->assertOk();
        $this->assertSame([$sinAlcohol->id, $cerveza->id], array_column($menuB->json('rubros.0.subrubros'), 'id'));
    }

    public function test_non_owner_cannot_view_or_reorder_another_commerces_categories(): void
    {
        $data = $this->seedCommerceWithCategories('protected-resto');
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser, 'sanctum')
            ->getJson("/api/auth/commerces/{$data['commerce']->id}/categories")
            ->assertUnauthorized();

        $this->actingAs($otherUser, 'sanctum')
            ->putJson("/api/auth/commerces/{$data['commerce']->id}/categories/order", [
                'rubros' => [
                    ['id' => $data['bebidas']->id, 'sort' => 0],
                ],
            ])
            ->assertUnauthorized();
    }

    public function test_admin_can_fetch_and_reorder_any_commerce_categories(): void
    {
        $data = $this->seedCommerceWithCategories('admin-target');
        $admin = User::factory()->create(['admin' => 1]);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/auth/commerces/{$data['commerce']->id}/categories/order", [
                'rubros' => [
                    ['id' => $data['bebidas']->id, 'sort' => 0],
                    ['id' => $data['cocina']->id, 'sort' => 1],
                ],
            ])
            ->assertOk();
    }

    public function test_owner_can_customize_highlighted_slideable_and_is_general_flags_reflected_on_public_menu(): void
    {
        $data = $this->seedCommerceWithCategories('flags-resto');
        $commerce = $data['commerce'];
        $owner = $data['owner'];

        $update = $this->actingAs($owner, 'sanctum')
            ->putJson("/api/auth/commerces/{$commerce->id}/categories/order", [
                'rubros' => [
                    [
                        'id' => $data['cocina']->id,
                        'sort' => 0,
                        'highlighted' => true,
                        'subrubros' => [
                            ['id' => $data['entradas']->id, 'sort' => 0, 'slideable' => true, 'is_general' => true],
                            ['id' => $data['burgers']->id, 'sort' => 1, 'slideable' => false, 'is_general' => false],
                            ['id' => $data['postres']->id, 'sort' => 2, 'slideable' => false, 'is_general' => false],
                        ],
                    ],
                    [
                        'id' => $data['bebidas']->id,
                        'sort' => 1,
                        'highlighted' => false,
                        'subrubros' => [
                            ['id' => $data['cervezas']->id, 'sort' => 0, 'slideable' => true, 'is_general' => true],
                        ],
                    ],
                ],
            ]);

        $update->assertOk();
        $this->assertTrue($update->json('rubros.0.highlighted'));
        $this->assertFalse($update->json('rubros.1.highlighted'));
        $this->assertTrue($update->json('rubros.0.subrubros.0.slideable'));
        $this->assertTrue($update->json('rubros.0.subrubros.0.is_general'));
        $this->assertFalse($update->json('rubros.0.subrubros.1.slideable'));
        $this->assertTrue($update->json('rubros.1.subrubros.0.slideable'));
        $this->assertTrue($update->json('rubros.1.subrubros.0.is_general'));

        // Sort-only update (without flag keys) preserves existing display flags
        $sortOnly = $this->actingAs($owner, 'sanctum')
            ->putJson("/api/auth/commerces/{$commerce->id}/categories/order", [
                'rubros' => [
                    [
                        'id' => $data['cocina']->id,
                        'sort' => 0,
                        'subrubros' => [
                            ['id' => $data['entradas']->id, 'sort' => 0],
                        ],
                    ],
                ],
            ]);
        $sortOnly->assertOk();
        $this->assertTrue($sortOnly->json('rubros.0.highlighted'));
        $this->assertTrue($sortOnly->json('rubros.0.subrubros.0.slideable'));
        $this->assertTrue($sortOnly->json('rubros.0.subrubros.0.is_general'));

        // Verify public storefront API reflects every updated display flag
        $this->app['auth']->forgetGuards();
        $publicMenu = $this->getJson("/api/{$commerce->name}")->assertOk();
        $this->assertEquals(1, $publicMenu->json('rubros.0.pivot.highlighted'));
        $this->assertEquals(0, $publicMenu->json('rubros.1.pivot.highlighted'));
        $this->assertTrue($publicMenu->json('rubros.0.subrubros.0.is_general'));
        $this->assertEquals(1, $publicMenu->json('rubros.0.subrubros.0.commerces.0.pivot.slideable'));
        $this->assertEquals(0, $publicMenu->json('rubros.0.subrubros.1.commerces.0.pivot.slideable'));
        $this->assertTrue($publicMenu->json('rubros.1.subrubros.0.is_general'));
        $this->assertEquals(1, $publicMenu->json('rubros.1.subrubros.0.commerces.0.pivot.slideable'));
    }

    public function test_display_flags_are_strictly_isolated_per_commerce_on_shared_categories(): void
    {
        $commerceA = Commerce::factory()->create(['name' => 'flags-a']);
        $commerceB = Commerce::factory()->create(['name' => 'flags-b']);
        $ownerA = User::factory()->create();
        $commerceA->users()->attach($ownerA->id);

        $bebidas = Rubro::factory()->create(['name' => 'Bebidas Shared Flags', 'link_name' => 'bebidas-shared-flags']);
        $tragos = Subrubro::factory()->create(['rubro_id' => $bebidas->id, 'name' => 'Tragos Shared', 'sort' => 1, 'is_general' => false]);

        foreach ([$commerceA, $commerceB] as $c) {
            $c->rubros()->attach($bebidas->id, ['sort' => 1, 'highlighted' => 0]);
            $c->subrubros()->attach([$tragos->id => ['slideable' => 0]]);
            Product::factory()->create(['commerce_id' => $c->id, 'subrubro_id' => $tragos->id, 'code' => 301]);
        }

        // Commerce A turns ON highlighted, slideable, and is_general
        $this->actingAs($ownerA, 'sanctum')
            ->putJson("/api/auth/commerces/{$commerceA->id}/categories/order", [
                'rubros' => [
                    [
                        'id' => $bebidas->id,
                        'sort' => 0,
                        'highlighted' => true,
                        'subrubros' => [
                            ['id' => $tragos->id, 'sort' => 0, 'slideable' => true, 'is_general' => true],
                        ],
                    ],
                ],
            ])
            ->assertOk();

        $this->app['auth']->forgetGuards();

        // Commerce A sees all 3 flags ON
        $menuA = $this->getJson('/api/flags-a')->assertOk();
        $this->assertEquals(1, $menuA->json('rubros.0.pivot.highlighted'));
        $this->assertEquals(1, $menuA->json('rubros.0.subrubros.0.commerces.0.pivot.slideable'));
        $this->assertTrue($menuA->json('rubros.0.subrubros.0.is_general'));

        // Commerce B keeps all 3 flags OFF untouched!
        $menuB = $this->getJson('/api/flags-b')->assertOk();
        $this->assertEquals(0, $menuB->json('rubros.0.pivot.highlighted'));
        $this->assertEquals(0, $menuB->json('rubros.0.subrubros.0.commerces.0.pivot.slideable'));
        $this->assertFalse($menuB->json('rubros.0.subrubros.0.is_general'));
    }
}
