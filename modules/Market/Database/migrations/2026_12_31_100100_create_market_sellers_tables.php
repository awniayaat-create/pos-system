<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sellers from outside the shop: they fill in their own store and menu, the management approves, and the app keeps their account. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_stores', function (Blueprint $table) {
            $table->boolean('is_partner')->default(false);         // an outside seller: own menu, commission, dues
            $table->boolean('auto_approve')->default(false);       // trusted: changes show at once
            $table->decimal('commission', 5, 2)->default(0);       // percent of the food
            $table->unsignedBigInteger('root_category_id')->nullable(); // new sections go under it
            $table->timestamp('open_requested_at')->nullable();
        });

        Schema::table('market_applications', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->constrained('market_stores')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        });

        // What a seller wants to show: a new item, a change to one, a section's name, or the store's own details.
        Schema::create('market_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('market_stores')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);                            // item | section | store
            $table->unsignedBigInteger('target_id')->nullable();   // product or category; null = new
            $table->json('data');
            $table->unsignedInteger('rev')->default(1);            // moves with each edit: what was looked at is what gets approved
            $table->string('state', 10)->default('pending');       // pending | approved | rejected
            $table->string('reason', 200)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'state']);
        });

        // A one-time code: the person picks their own password with it, so nobody else ever knows it.
        Schema::create('market_access_codes', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('code');                                // hashed
            $table->unsignedTinyInteger('tries')->default(0);
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // A store's account with the shop. Rows are only ever added. Plus = the shop owes the store.
        Schema::create('market_dues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('market_stores')->restrictOnDelete();
            $table->string('kind', 10);                            // sale | payment | correction
            $table->uuid('order_uuid')->nullable()->unique();
            $table->string('number', 40)->nullable();
            $table->bigInteger('sales')->default(0);               // the food, less the store's own offer
            $table->bigInteger('commission')->default(0);
            $table->bigInteger('amount');
            $table->boolean('cash_at_store')->default(false);      // picked up and paid there
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['store_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['market_dues', 'market_access_codes', 'market_changes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('market_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('store_id');
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::table('market_stores', fn (Blueprint $table) => $table->dropColumn(['is_partner', 'auto_approve', 'commission', 'root_category_id', 'open_requested_at']));
    }
};
