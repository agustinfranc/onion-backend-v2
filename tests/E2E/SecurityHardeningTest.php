<?php

namespace Tests\E2E;

use App\Models\Commerce;
use App\Models\Product;
use App\Models\ProductHashtag;
use App\Models\ProductPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_modify_or_delete_another_commerces_product_prices_via_idor(): void
    {
        $victimCommerce = Commerce::factory()->create();
        $victimProduct = Product::factory()->create(['commerce_id' => $victimCommerce->id]);

        $victimPriceToTamper = new ProductPrice(['name' => 'Grande', 'price' => 15000]);
        $victimProduct->product_prices()->save($victimPriceToTamper);

        $victimPriceToDelete = new ProductPrice(['name' => 'Chica', 'price' => 10000]);
        $victimProduct->product_prices()->save($victimPriceToDelete);

        $attacker = User::factory()->create();
        $attackerCommerce = Commerce::factory()->create();
        $attackerCommerce->users()->attach($attacker->id);
        $attackerProduct = Product::factory()->create(['commerce_id' => $attackerCommerce->id]);

        $payload = $attackerProduct->toArray();
        $payload['subrubro'] = ['id' => $attackerProduct->subrubro_id];
        $payload['product_prices'] = [
            ['id' => $victimPriceToTamper->id, 'name' => 'Hacked', 'price' => 1],
            ['id' => $victimPriceToDelete->id, 'deleted_at' => '2027-01-01 00:00:00'],
        ];

        $this->actingAs($attacker, 'sanctum')
            ->putJson("/api/auth/products/{$attackerProduct->id}", $payload)
            ->assertOk();

        $victimPriceToTamper->refresh();
        $victimPriceToDelete->refresh();

        $this->assertSame('Grande', $victimPriceToTamper->name);
        $this->assertEquals(15000, $victimPriceToTamper->price);
        $this->assertNull($victimPriceToDelete->deleted_at);
    }

    public function test_user_cannot_modify_or_delete_another_commerces_product_hashtags_via_idor(): void
    {
        $victimCommerce = Commerce::factory()->create();
        $victimProduct = Product::factory()->create(['commerce_id' => $victimCommerce->id]);

        $victimTagToTamper = new ProductHashtag(['name' => 'Vegano', 'to' => 'vegano']);
        $victimProduct->product_hashtags()->save($victimTagToTamper);

        $victimTagToDelete = new ProductHashtag(['name' => 'Sin TACC', 'to' => 'sintacc']);
        $victimProduct->product_hashtags()->save($victimTagToDelete);

        $attacker = User::factory()->create();
        $attackerCommerce = Commerce::factory()->create();
        $attackerCommerce->users()->attach($attacker->id);
        $attackerProduct = Product::factory()->create(['commerce_id' => $attackerCommerce->id]);

        $payload = $attackerProduct->toArray();
        $payload['subrubro'] = ['id' => $attackerProduct->subrubro_id];
        $payload['product_hashtags'] = [
            ['id' => $victimTagToTamper->id, 'name' => 'Pwned', 'to' => 'pwned'],
            ['id' => $victimTagToDelete->id, 'deleted_at' => '2027-01-01 00:00:00'],
        ];

        $this->actingAs($attacker, 'sanctum')
            ->putJson("/api/auth/products/{$attackerProduct->id}", $payload)
            ->assertOk();

        $victimTagToTamper->refresh();
        $victimTagToDelete->refresh();

        $this->assertSame('Vegano', $victimTagToTamper->name);
        $this->assertNull($victimTagToDelete->deleted_at);
    }

    public function test_commerce_and_product_upload_reject_html_svg_and_script_files(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $commerce = Commerce::factory()->create();
        $commerce->users()->attach($user->id);
        $product = Product::factory()->create(['commerce_id' => $commerce->id]);

        $badFiles = [
            UploadedFile::fake()->createWithContent('xss.html', '<html><script>alert(1)</script></html>'),
            UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
            UploadedFile::fake()->createWithContent('shell.php', '<?php phpinfo(); ?>'),
        ];

        foreach ($badFiles as $badFile) {
            $this->actingAs($user, 'sanctum')
                ->postJson("/api/auth/commerces/{$commerce->id}/upload", ['avatar' => $badFile])
                ->assertStatus(422);

            $this->actingAs($user, 'sanctum')
                ->postJson("/api/auth/products/{$product->id}/upload", ['image' => $badFile])
                ->assertStatus(422);
        }

        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_login_endpoint_throttles_brute_force_attempts_per_email(): void
    {
        $target = User::factory()->create(['email' => 'target-merchant@onion.ar']);
        $other = User::factory()->create(['email' => 'other-merchant@onion.ar']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/token', [
                'email' => $target->email,
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $this->postJson('/api/token', [
            'email' => $target->email,
            'password' => 'password',
        ])->assertStatus(429);

        // Another merchant logging in from the same IP is still allowed under the per-IP cap
        $this->postJson('/api/token', [
            'email' => $other->email,
            'password' => 'password',
        ])->assertOk();
    }
}
