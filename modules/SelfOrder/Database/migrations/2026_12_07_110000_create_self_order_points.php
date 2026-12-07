<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where customers order by themselves: a table's QR code, a kiosk, or a counter poster.
        Schema::create('self_order_points', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);              // "Table 5", "Kiosk 1"
            $table->string('kind', 10)->default('table'); // table | kiosk | counter
            $table->string('token', 40)->unique();   // in the QR link; a new one cuts off old prints
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('self_order_points');
    }
};
