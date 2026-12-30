<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customers' delivery app: its accounts, the restaurants and shops it lists (each sells some
 * categories of the catalog), and what the app adds to a channel order.
 */
return new class extends Migration
{
    public function up(): void
    {
        // App customers. Never staff users: they have their own table and their own tokens.
        Schema::create('market_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('phone', 20)->unique();             // 9647…, as WhatsApp::normalize() writes it
            $table->string('password');
            $table->timestamp('verified_at')->nullable();      // confirmed with a code
            $table->unsignedBigInteger('customer_id')->nullable()->index(); // Customers module, from the first order
            $table->boolean('is_blocked')->default(false);
            $table->timestamps();
        });

        Schema::create('market_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->char('token', 64)->unique();               // sha256 of the token on the phone
            $table->string('device', 80)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('market_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->string('label', 40);                       // home, work…
            $table->string('area', 80)->nullable();
            $table->string('details', 300);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('market_stores', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('kind', 16)->default('restaurant'); // restaurant | market | sweets | cafe | pharmacy | shop
            $table->json('tags')->nullable();                  // ["برغر", "بيتزا"]: the chips on the home page
            $table->string('description', 300)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('art', 32)->nullable();             // the app's own drawing, when there is no photo
            $table->string('color', 9)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address', 300)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->json('category_ids')->nullable();          // what it sells; null = the whole catalog
            $table->json('hours')->nullable();                 // {"0": ["10:00","23:00"], …} 0 = Sunday; null = always open
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('paused_until')->nullable();     // busy
            $table->bigInteger('min_order')->default(0);
            $table->bigInteger('delivery_fee')->default(0);    // up to base_km
            $table->decimal('base_km', 5, 2)->default(3);
            $table->bigInteger('fee_per_km')->default(0);      // each started kilometre after
            $table->decimal('max_km', 5, 2)->nullable();       // null = everywhere
            $table->bigInteger('free_over')->nullable();       // free delivery from this subtotal
            $table->unsignedSmallInteger('prep_min')->default(20);
            $table->unsignedSmallInteger('prep_max')->default(40);
            $table->unsignedInteger('rating_sum')->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Who runs a restaurant in the partners' app (managers see them all).
        Schema::create('market_store_user', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained('market_stores')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['store_id', 'user_id']);
        });

        // What the app shows besides the catalog's name and price.
        Schema::create('market_product_details', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->primary();
            $table->string('description', 300)->nullable();
            $table->string('art', 32)->nullable();
            $table->boolean('is_popular')->default(false);
        });

        Schema::create('market_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 80);
            $table->string('subtitle', 120)->nullable();
            $table->string('image_path')->nullable();
            $table->string('art', 32)->nullable();
            $table->string('color', 9)->nullable();
            $table->foreignId('store_id')->nullable()->constrained('market_stores')->nullOnDelete();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // Codes lower the delivery fee (the food is sold at the shop's prices).
        Schema::create('market_coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('title', 80);
            $table->bigInteger('fee')->default(0);             // the delivery costs this instead; 0 = free
            $table->bigInteger('min_order')->default(0);
            $table->foreignId('store_id')->nullable()->constrained('market_stores')->cascadeOnDelete();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('per_account')->default(1);
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // The app's side of a channel order (same uuid).
        Schema::create('market_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('account_id')->nullable()->constrained('market_accounts')->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('market_stores')->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained('market_coupons')->nullOnDelete();
            $table->string('kind', 8)->default('store');       // store | errand
            $table->string('client_key', 64);                  // one tap = one order, however often it is sent
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('delivery_fee')->default(0);
            $table->json('errand')->nullable();                // {type, what, pickup: {address, phone, lat, lng}, phone}
            $table->unsignedSmallInteger('prep_minutes')->nullable(); // said by the restaurant when it accepts
            $table->unsignedTinyInteger('stars')->nullable();
            $table->unsignedTinyInteger('driver_stars')->nullable();
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'client_key']);
            $table->index(['store_id', 'created_at']);
        });

        Schema::create('market_favorites', function (Blueprint $table) {
            $table->foreignId('account_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('market_stores')->cascadeOnDelete();
            $table->primary(['account_id', 'store_id']);
        });
    }

    public function down(): void
    {
        foreach (['market_favorites', 'market_orders', 'market_coupons', 'market_banners', 'market_product_details', 'market_store_user', 'market_stores', 'market_addresses', 'market_tokens', 'market_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
