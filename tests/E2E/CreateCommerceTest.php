<?php

namespace Tests\E2E;

use App\Models\Commerce;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Testing\Fluent\AssertableJson;

class CreateCommerceTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_commerce()
    {
        $currency = Currency::factory()->create();
        $commerce = Commerce::factory()->make([
            'currency_id' => $currency->id,
        ])->toArray();
        $user = User::factory()->create();


        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/commerces', $commerce);


        $this->assertAuthenticated('sanctum');

        $response->assertCreated()
            ->assertJson($commerce);
    }

    public function test_can_update_commerce()
    {
        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();

        $commerce->users()->attach($user->id);


        $response = $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, ['fullname' => 'Custom Fake Fullname']);


        $this->assertAuthenticated('sanctum');

        $response->assertOk()
            ->assertJson(['fullname' => 'Custom Fake Fullname']);
    }

    public function test_can_update_commerce_with_unchanged_fullname()
    {
        $commerce = Commerce::factory()->create([
            'fullname' => 'Marlon Resto Bar',
        ]);
        $user = User::factory()->create();

        $commerce->users()->attach($user->id);

        $response = $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, ['fullname' => $commerce->fullname]);

        $response->assertOk()
            ->assertJson(['fullname' => $commerce->fullname]);
    }

    public function test_admin_can_update_any_commerce()
    {
        $commerce = Commerce::factory()->create();
        $user = User::factory()->create([
            'admin' => 1,
        ]);


        $response = $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, ['fullname' => 'Custom Fake Fullname']);


        $response->assertOk();
    }

    public function test_user_cannot_update_not_own_commerce()
    {
        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();


        $response = $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, ['fullname' => 'Custom Fake Fullname']);


        $response->assertUnauthorized();
    }

    public function test_cannot_create_commerce_name_is_taken()
    {
        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();

        $commerceArray = $commerce->toArray();
        $commerceArray['currency'] = ['id' => $commerce->currency_id];


        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/commerces', $commerceArray);


        $this->assertAuthenticated('sanctum');

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);
    }
}