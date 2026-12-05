<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 16);                  // percent | buy_x_get_y
            $table->string('applies_to', 16)->default('all'); // all | product | category
            $table->json('product_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->decimal('percent', 6, 2)->default(0);
            $table->decimal('min_qty', 14, 3)->default(0);
            $table->unsignedInteger('buy_qty')->default(0);
            $table->unsignedInteger('free_qty')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->json('weekdays')->nullable();        // 0 = Sunday … 6 = Saturday
            $table->string('time_from', 5)->nullable();  // "16:00"
            $table->string('time_to', 5)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }
};
