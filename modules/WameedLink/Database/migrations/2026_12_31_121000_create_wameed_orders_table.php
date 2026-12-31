<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wameed_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();             // the order's uuid at Wameed
            $table->string('number', 32);
            $table->string('state', 16);                // as Wameed last said
            $table->string('want', 16)->nullable();     // what the till did and Wameed has not heard yet
            $table->string('reason')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('error')->nullable();
            $table->boolean('done')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wameed_orders');
    }
};
