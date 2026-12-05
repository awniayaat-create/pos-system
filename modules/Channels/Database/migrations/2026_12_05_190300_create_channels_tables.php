<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where orders come from besides the counter: delivery apps, the phone, a website.
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();       // talabat, toters, phone, …: kept on each order
            $table->string('name', 80);
            $table->string('kind', 12)->default('app'); // app | phone | web
            $table->string('color', 9)->nullable();
            $table->decimal('commission_percent', 5, 2)->default(0); // what the app keeps, for the channel report
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete(); // prepaid on the app: settled with this
            $table->text('token')->nullable();          // encrypted: the app's key for our API, and the webhook signature
            $table->string('webhook_url')->nullable();  // we tell the app about sold out items and order states
            $table->boolean('auto_accept')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('channel_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();             // becomes the paid order's client_uuid
            $table->foreignId('channel_id')->constrained();
            $table->string('external_id', 80)->nullable(); // the app's order number
            $table->string('number', 20);
            $table->string('state', 12)->default('new');   // new | accepted | ready | out | delivered | cancelled
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 40)->nullable()->index();
            $table->string('address', 500)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->json('lines');                        // [{key, product_id, name, quantity, unit_price, note}]
            $table->bigInteger('total');
            $table->boolean('prepaid')->default(false);   // paid on the app
            $table->string('note', 500)->nullable();
            $table->string('courier', 80)->nullable();    // driver or the app's courier
            $table->unsignedBigInteger('pos_order_id')->nullable()->index(); // once paid at a register
            $table->string('cancel_reason', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable(); // call center agent
            $table->timestamp('due_at')->nullable();      // pre-orders: wanted at
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('out_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['channel_id', 'external_id']);
            $table->index(['state', 'created_at']);
        });

        DB::table('channels')->insert([
            'code' => 'phone', 'name' => 'هاتف', 'kind' => 'phone', 'color' => '#0ea5e9', 'auto_accept' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_orders');
        Schema::dropIfExists('channels');
    }
};
