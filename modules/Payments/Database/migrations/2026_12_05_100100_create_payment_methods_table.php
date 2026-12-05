<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 16); // PaymentType
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->string('journal_code', 32)->nullable(); // for the accounting export
            $table->timestamps();
        });

        // Every shop takes cash; the drawer count depends on it.
        DB::table('payment_methods')->insert([
            ['name' => 'نقد', 'type' => 'cash', 'is_active' => true, 'sort' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'بطاقة', 'type' => 'card', 'is_active' => true, 'sort' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
