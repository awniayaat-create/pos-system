<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('phone', 40)->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // signs in to the driver app
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Where a customer gets deliveries; the call center picks one.
        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index(); // Customers module
            $table->string('label', 40)->nullable();            // home, work…
            $table->string('area', 80)->nullable();
            $table->string('address', 400);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // One trip of one order with one driver.
        Schema::create('delivery_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('channel_order_uuid')->unique();
            $table->foreignId('driver_id')->constrained();
            $table->string('number', 20);
            $table->bigInteger('to_collect')->default(0); // cash the driver takes from the customer (0 when paid on the app)
            $table->timestamp('out_at');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['driver_id', 'out_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_runs');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('drivers');
    }
};
