<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Money off the food, problems with an order, notices, inviting friends and weekly orders. */
return new class extends Migration
{
    public function up(): void
    {
        // A code lowers the delivery fee, or takes money off the food.
        Schema::table('market_coupons', function (Blueprint $table) {
            $table->string('gives', 10)->default('delivery');   // delivery | food
            $table->unsignedTinyInteger('percent')->default(0); // food: this percent, or a fixed amount
            $table->bigInteger('amount')->default(0);           // food: the fixed amount; with a percent, the most it takes off (0 = no limit)
        });

        // A store's own offer needs no code.
        Schema::table('market_stores', function (Blueprint $table) {
            $table->unsignedTinyInteger('offer_percent')->default(0);
            $table->bigInteger('offer_min')->default(0);
            $table->bigInteger('offer_max')->default(0);
            $table->date('offer_ends_on')->nullable();
        });

        Schema::table('market_orders', function (Blueprint $table) {
            $table->bigInteger('discount')->default(0);
        });

        Schema::table('market_accounts', function (Blueprint $table) {
            $table->string('invite_code', 12)->nullable()->unique();
        });

        Schema::create('market_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inviter_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('market_accounts')->nullOnDelete();
            $table->string('who', 64)->unique(); // hash of the friend's number: a number is invited once, even after its account is deleted
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('market_problems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained('market_accounts')->nullOnDelete();
            $table->uuid('order_uuid')->unique(); // one per order; writing again adds to it while it is open
            $table->string('kind', 16);
            $table->string('note', 500)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('state', 10)->default('new')->index(); // new | seen | solved
            $table->string('answer', 500)->nullable();
            $table->foreignId('coupon_id')->nullable()->constrained('market_coupons')->nullOnDelete();
            $table->timestamps();
        });

        // What the app tells the customer: their order's steps, answers, rewards.
        Schema::create('market_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('title', 120);
            $table->string('body', 300)->nullable();
            $table->uuid('order_uuid')->nullable();
            $table->string('once', 80)->nullable()->unique(); // said once, however often the event comes
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'id']);
        });

        Schema::create('market_repeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('market_stores')->cascadeOnDelete();
            $table->foreignId('address_id')->nullable()->constrained('market_addresses')->nullOnDelete();
            $table->boolean('pickup')->default(false);
            $table->json('lines');           // as the cart sends them
            $table->string('summary', 200);  // "2 × Burger، Cola", for the list
            $table->json('days');            // 0 = Sunday … 6 = Saturday
            $table->string('time', 5);
            $table->string('note', 300)->nullable();
            $table->bigInteger('total');     // agreed: it never orders for more without asking
            $table->boolean('is_active')->default(true);
            $table->timestamp('next_at')->nullable()->index();
            $table->string('problem', 300)->nullable(); // why the last one was not ordered
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['market_repeats', 'market_notices', 'market_problems', 'market_invites'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('market_accounts', fn (Blueprint $table) => $table->dropUnique(['invite_code']));
        Schema::table('market_accounts', fn (Blueprint $table) => $table->dropColumn('invite_code'));
        Schema::table('market_orders', fn (Blueprint $table) => $table->dropColumn('discount'));
        Schema::table('market_stores', fn (Blueprint $table) => $table->dropColumn(['offer_percent', 'offer_min', 'offer_max', 'offer_ends_on']));
        Schema::table('market_coupons', fn (Blueprint $table) => $table->dropColumn(['gives', 'percent', 'amount']));
    }
};
