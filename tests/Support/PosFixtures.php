<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\Tax;
use Modules\Sessions\Actions\OpenSession;
use Modules\Sessions\Models\PosConfig;
use Modules\Sessions\Models\PosSession;

/** Builders for tests that sell things. */
trait PosFixtures
{
    protected function register(string $code = 'C01'): PosConfig
    {
        $config = PosConfig::create(['name' => 'Main', 'code' => $code]);
        DB::table('pos_config_payment_method')->insert(DB::table('payment_methods')->pluck('id')->map(fn ($id) => ['pos_config_id' => $config->id, 'payment_method_id' => $id])->all());

        return $config;
    }

    protected function openSession(?User $user = null, int $openingCash = 0, ?PosConfig $config = null): PosSession
    {
        return app(OpenSession::class)($config ?? $this->register(), $user ?? User::factory()->role('cashier')->create(), $openingCash);
    }

    protected function product(int $price = 1000, array $attributes = [], ?Tax $tax = null): Product
    {
        $product = Product::factory()->create(['price' => $price] + $attributes);
        if ($tax) {
            $product->taxes()->attach($tax);
        }

        return $product;
    }

    protected function cashId(): int
    {
        return (int) DB::table('payment_methods')->where('type', 'cash')->value('id');
    }

    protected function cardId(): int
    {
        return (int) DB::table('payment_methods')->where('type', 'card')->value('id');
    }

    /** An order payload as the cashier screen sends it. */
    protected function orderPayload(PosSession $session, array $lines, ?array $payments = null, array $extra = []): array
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += (int) round($line['unit_price'] * (float) $line['quantity']);
        }

        return array_merge([
            'client_uuid' => (string) Str::uuid(),
            'session_id' => $session->id,
            'ordered_at' => now()->toIso8601String(),
            'lines' => $lines,
            'payments' => $payments ?? [['method_id' => $this->cashId(), 'amount' => $total]],
        ], $extra);
    }

    protected function line(Product $product, string $qty = '1', array $extra = []): array
    {
        return ['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $product->price] + $extra;
    }
}
