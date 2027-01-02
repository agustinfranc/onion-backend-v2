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

    public function test_owner_can_update_and_reset_accent_color_even_with_blank_fullname()
    {
        $commerce = Commerce::factory()->create([
            'name' => 'chamuyo-test',
            'fullname' => '',
        ]);
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        // Set custom forest green accent color without modifying blank fullname
        $response = $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, [
                'accent_color' => '#144D3C',
            ]);

        $response->assertOk()
            ->assertJson([
                'fullname' => '',
                'accent_color' => '#144d3c',
            ]);

        // Public endpoints expose accent_color
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/chamuyo-test?simplified=true')
            ->assertOk()
            ->assertJson(['accent_color' => '#144d3c']);

        // Reset back to default (null)
        $reset = $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, [
                'accent_color' => null,
            ]);

        $reset->assertOk()
            ->assertJson(['accent_color' => null]);
    }

    public function test_update_commerce_rejects_invalid_accent_color()
    {
        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, [
                'accent_color' => 'green',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['accent_color']);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/auth/commerces/' . $commerce->id, [
                'accent_color' => '#123',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['accent_color']);
    }
}