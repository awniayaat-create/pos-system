<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A store's own Nuqta tills: the key they call with, and which of their products is which item here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained('market_stores')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // who made the code
            $table->string('token_hash', 64);
            $table->string('installation', 64)->nullable(); // the copy of Nuqta that answered to it
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('menu_at')->nullable();
            $table->timestamps();
        });

        Schema::create('market_link_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('market_stores')->cascadeOnDelete();
            $table->string('ref', 40);                             // the product's id at the store
            $table->unsignedBigInteger('product_id')->nullable()->index(); // here, once approved
            $table->unsignedBigInteger('change_id')->nullable();   // what waits for approval
            $table->json('data');                                  // as the store last sent it
            $table->json('availability')->nullable();              // what was last switched here
            $table->string('photo', 64)->nullable();               // the photo's mark at the store
            $table->timestamps();
            $table->unique(['store_id', 'ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_link_items');
        Schema::dropIfExists('market_links');
    }
};
