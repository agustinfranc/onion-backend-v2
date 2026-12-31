<?php

namespace Tests\E2E;

use App\Models\Commerce;
use App\Models\Product;
use App\Models\Rubro;
use App\Models\Subrubro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductValidationTest extends TestCase
{
    use RefreshDatabase;

    private function createAuthenticatedContext(): array
    {
        $commerce = Commerce::factory()->create();
        $user = User::factory()->create();
        $commerce->users()->attach($user->id);

        $rubro = new Rubro();
        $rubro->name = 'Combos';
        $rubro->save();

        $subrubro = new Subrubro();
        $subrubro->name = 'Eventos';
        $subrubro->rubro()->associate($rubro);
        $subrubro->save();

        return [$user, $commerce, $rubro, $subrubro];
    }

    public function test_product_allows_large_decimal_prices_above_one_million(): void
    {
        [$user, $commerce, , $subrubro] = $this->createAuthenticatedContext();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/products", [
                'name' => 'Catering 50 personas',
                'price' => '1500000.50',
                'subrubro' => ['id' => $subrubro->id],
                'product_prices' => [
                    ['name' => 'VIP 100 personas', 'price' => '$2750000'],
                ],
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('products', [
            'name' => 'Catering 50 personas',
            'price' => 1500000.50,
        ]);
        $this->assertDatabaseHas('product_prices', [
            'name' => 'VIP 100 personas',
            'price' => 2750000.00,
        ]);
    }

    public function test_product_strips_leading_dollar_sign_and_handles_blank_price(): void
    {
        [$user, $commerce, , $subrubro] = $this->createAuthenticatedContext();

        $withDollar = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/products", [
                'name' => 'Empanada',
                'price' => '$2500',
                'subrubro' => ['id' => $subrubro->id],
            ]);

        $withDollar->assertCreated();
        $this->assertDatabaseHas('products', [
            'name' => 'Empanada',
            'price' => 2500.00,
        ]);

        $blankPrice = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/products", [
                'name' => 'Consulta',
                'price' => '   ',
                'subrubro' => ['id' => $subrubro->id],
            ]);

        $blankPrice->assertCreated();
        $this->assertDatabaseHas('products', [
            'name' => 'Consulta',
            'price' => null,
        ]);
    }

    public function test_product_rejects_non_numeric_and_out_of_range_prices_with_422(): void
    {
        [$user, $commerce, , $subrubro] = $this->createAuthenticatedContext();

        $nonNumeric = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/products", [
                'name' => 'Torta especial',
                'price' => 'Por Encargo',
                'subrubro' => ['id' => $subrubro->id],
            ]);

        $nonNumeric->assertStatus(422)->assertJsonValidationErrors(['price']);

        $tooLarge = $this->actingAs($user, 'sanctum')
            ->postJson("/api/auth/commerces/{$commerce->id}/products", [
                'name' => 'Overflow',
                'price' => '999999999999',
                'subrubro' => ['id' => $subrubro->id],
            ]);

        $tooLarge->assertStatus(422)->assertJsonValidationErrors(['price']);
    }

    public function test_product_update_handles_subrubro_switch_cleanly(): void
    {
        [$user, $commerce, $rubro, $subrubro] = $this->createAuthenticatedContext();

        $otherSubrubro = new Subrubro();
        $otherSubrubro->name = 'Promociones';
        $otherSubrubro->rubro()->associate($rubro);
        $otherSubrubro->save();

        $product = new Product();
        $product->name = 'Burger';
        $product->price = 12000;
        $product->commerce()->associate($commerce);
        $product->subrubro()->associate($subrubro);
        $product->save();

        $response = $this->actingAs($user, 'sanctum')
            ->putJson("/api/auth/products/{$product->id}", [
                'name' => 'Burger Deluxe',
                'price' => '1850000',
                'subrubro' => ['id' => $otherSubrubro->id],
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Burger Deluxe',
            'price' => 1850000.00,
            'subrubro_id' => $otherSubrubro->id,
        ]);
    }
}
