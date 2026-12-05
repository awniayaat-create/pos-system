<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Floors and tables, kitchen stations, product options (size, extras), the
 * open tickets of tables (shared between the cashier, waiters and the kitchen)
 * and the kitchen tickets shown on the kitchen display.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_floors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pos_config_id')->nullable(); // null = every register
            $table->string('name', 80);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('restaurant_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('floor_id')->constrained('restaurant_floors')->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('seats')->default(4);
            $table->string('shape', 10)->default('square'); // square | round
            // Position and size on the floor plan, in grid cells (a 24 × 16 grid).
            $table->unsignedSmallInteger('x')->default(0);
            $table->unsignedSmallInteger('y')->default(0);
            $table->unsignedSmallInteger('w')->default(2);
            $table->unsignedSmallInteger('h')->default(2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('kitchen_stations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->json('category_ids')->nullable(); // empty = everything not sent elsewhere
            $table->string('printer', 40)->nullable(); // bridge printer name; null = display only
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('option_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedSmallInteger('min_choices')->default(0);
            $table->unsignedSmallInteger('max_choices')->default(1); // 0 = no limit
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->bigInteger('price')->default(0); // added to the product price
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('product_option_groups', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id');
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->primary(['product_id', 'option_group_id']);
        });

        Schema::create('restaurant_tickets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // becomes the paid order's client_uuid
            $table->unsignedBigInteger('pos_config_id');
            $table->foreignId('table_id')->nullable()->constrained('restaurant_tables')->nullOnDelete();
            $table->string('label', 60)->nullable(); // takeaway name, or a split's suffix
            $table->unsignedSmallInteger('guests')->default(0);
            $table->unsignedBigInteger('waiter_id')->nullable();
            $table->string('state', 12)->default('open'); // open | paid | cancelled
            $table->json('lines');
            $table->bigInteger('total')->default(0); // as the device priced it, for the floor plan
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['pos_config_id', 'state']);
        });

        Schema::create('kitchen_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('kitchen_stations')->nullOnDelete();
            $table->unsignedInteger('number');
            $table->string('table_name', 60)->nullable();
            $table->string('waiter_name', 80)->nullable();
            $table->json('items'); // [{name, quantity, options, note, done}]
            $table->string('state', 12)->default('new'); // new | ready | served
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'station_id']);
        });
    }

    public function down(): void
    {
        foreach (['kitchen_tickets', 'restaurant_tickets', 'product_option_groups', 'options', 'option_groups', 'kitchen_stations', 'restaurant_tables', 'restaurant_floors'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
