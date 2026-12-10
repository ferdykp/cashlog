<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Asset;
use App\Models\MarketPrice;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Services\Market\GoldPriceService;
use App\Services\WhatsApp\ProactiveWhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AssetPricingTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSources(): void
    {
        config([
            'services.gold_price.buyback_url' => 'https://lm.test/sell',
            'services.gold_price.spot_url' => 'https://spot.test/xau',
            'services.gold_price.fx_url' => 'https://fx.test/usd',
        ]);
        Http::fake([
            'lm.test/*' => Http::response('<html><script>var x="Rp 9.999.999";</script><div class="price"><h3>Harga Buyback</h3><p>Rp 2.150.000 / gram</p></div></html>'),
            'spot.test/*' => Http::response(['name' => 'Gold', 'price' => 4000]),
            'fx.test/*' => Http::response(['result' => 'success', 'rates' => ['IDR' => 16000]]),
        ]);
    }

    public function test_buyback_parser_reads_the_price_next_to_the_label(): void
    {
        $service = app(GoldPriceService::class);

        $this->assertSame('2150000.00', $service->parseBuyback('<p>Harga <b>Buyback</b>: Rp2.150.000</p>'));
        $this->assertNull($service->parseBuyback('<p>Buyback: Rp 12.000</p>'));
        $this->assertNull($service->parseBuyback('<p>Harga jual Rp 2.300.000</p>'));
    }

    public function test_daily_command_stores_prices_and_updates_auto_priced_gold_only(): void
    {
        $this->fakeSources();
        $user = User::factory()->create();
        $physical = Asset::create(['user_id' => $user->id, 'type' => 'gold', 'name' => 'Antam', 'storage_type' => 'physical', 'currency' => 'IDR']);
        $digital = Asset::create(['user_id' => $user->id, 'type' => 'gold', 'name' => 'Tabungan emas', 'storage_type' => 'digital', 'currency' => 'IDR']);
        $manual = Asset::create(['user_id' => $user->id, 'type' => 'gold', 'name' => 'Manual', 'storage_type' => 'physical', 'currency' => 'IDR', 'auto_price' => false]);

        $this->artisan('prices:gold')->assertSuccessful();
        $this->artisan('prices:gold')->assertSuccessful();

        $this->assertSame('2150000.00', (string) MarketPrice::latestFor(MarketPrice::GOLD_BUYBACK)->price);
        // 4000 USD/oz × 16.000 / 31,1034768 g
        $this->assertSame('2057647.78', (string) MarketPrice::latestFor(MarketPrice::GOLD_SPOT)->price);
        $this->assertSame('Logam Mulia (buyback)', $physical->prices()->latest('captured_at')->first()->source);
        $this->assertEquals(2057647.78, (float) $digital->prices()->latest('captured_at')->first()->price);
        $this->assertSame(0, $manual->prices()->count());
    }

    public function test_manual_price_stops_auto_pricing_until_user_switches_back(): void
    {
        $this->fakeSources();
        app(GoldPriceService::class)->fetch();
        $user = User::factory()->create();

        $asset = $this->actingAs($user)->postJson('/api/assets', [
            'type' => 'gold', 'name' => 'Antam 10 gr', 'storage_type' => 'physical', 'ownership_source' => 'existing',
            'initial_quantity' => '10', 'initial_date' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.auto_price', true)->assertJsonPath('data.price_source', 'Logam Mulia (buyback)')
            ->assertJsonPath('data.estimated_value', '21500000.00')->json('data');

        $this->postJson("/api/assets/{$asset['id']}/prices", ['price' => '2000000', 'source' => 'manual'])->assertOk();
        $this->getJson("/api/assets/{$asset['id']}")->assertJsonPath('data.auto_price', false)->assertJsonPath('data.estimated_value', '20000000.00');

        $this->travel(1)->minutes();
        $this->postJson("/api/assets/{$asset['id']}/auto-price")->assertOk()->assertJsonPath('data.auto_price', true);
        $this->getJson('/api/market-prices')->assertOk()->assertJsonPath('data.gold_buyback.price', '2150000.00');
    }

    public function test_existing_asset_does_not_touch_wallet_balance(): void
    {
        $user = User::factory()->create();
        $wallet = Account::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'balance' => '1000000']);

        $this->actingAs($user)->postJson('/api/assets', [
            'type' => 'rdpu', 'name' => 'RDPU Bibit', 'ownership_source' => 'existing', 'opening_mode' => 'value_only',
            'initial_current_value' => '5000000', 'initial_date' => now()->toDateString(), 'annual_yield' => '4.5',
        ])->assertCreated()->assertJsonPath('data.annual_yield', '4.500');

        $this->assertSame('1000000.00', (string) $wallet->fresh()->balance);
    }

    public function test_rdpu_projection_accrues_estimated_yield_since_last_update(): void
    {
        $user = User::factory()->create();
        $asset = $this->actingAs($user)->postJson('/api/assets', [
            'type' => 'rdpu', 'name' => 'RDPU', 'ownership_source' => 'existing', 'opening_mode' => 'value_only',
            'initial_current_value' => '10000000', 'initial_date' => now()->toDateString(),
        ])->json('data');
        $this->putJson("/api/assets/{$asset['id']}", ['name' => 'RDPU', 'annual_yield' => '3.65'])->assertOk();
        $this->postJson("/api/assets/{$asset['id']}/prices", ['price' => '10000000', 'source' => 'manual'])->assertOk();

        $this->travel(10)->days();

        // 10 juta × 3,65% × 10/365 = 10.000
        $this->getJson("/api/assets/{$asset['id']}")->assertJsonPath('data.estimated_value', '10000000.00')
            ->assertJsonPath('data.projected_value', '10010000.00');
    }

    public function test_monthly_reminder_lists_stale_manual_assets_once(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        WhatsAppConnection::create(['user_id' => $user->id, 'phone_number' => '6281234567890', 'status' => 'connected', 'verified_at' => now(), 'due_reminders_enabled' => true]);
        $asset = Asset::create(['user_id' => $user->id, 'type' => 'rdpu', 'name' => 'RDPU Bibit', 'valuation_mode' => 'value_only', 'manual_current_value' => '1000000', 'currency' => 'IDR']);
        $asset->prices()->create(['price' => '1000000', 'unit' => 'IDR/portfolio', 'source' => 'manual', 'captured_at' => now()->subDays(40)]);

        $this->assertStringContainsString('RDPU Bibit', app(ProactiveWhatsAppService::class)->assetUpdateReminder($user));

        $this->artisan('whatsapp:notify', ['type' => 'due-reminders'])->assertSuccessful();
        $this->artisan('whatsapp:notify', ['type' => 'due-reminders'])->assertSuccessful();
        $this->assertDatabaseCount('whatsapp_proactive_messages', 1);
    }
}
