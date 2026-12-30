<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The app's services: points, the wheel of luck, people looking for work, and joining the shop's network. */
return new class extends Migration
{
    public function up(): void
    {
        // A code won or bought with points is one customer's own.
        Schema::table('market_coupons', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->constrained('market_accounts')->cascadeOnDelete();
        });

        // A ledger: the balance is its sum.
        Schema::create('market_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->integer('points');
            $table->string('reason', 20); // order, wheel, reward
            $table->uuid('order_uuid')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('market_prizes', function (Blueprint $table) {
            $table->id();
            $table->string('label', 40);
            $table->string('kind', 10); // none, code, points
            $table->unsignedInteger('fee')->default(0); // code: what delivery costs with it
            $table->unsignedInteger('min_order')->default(0);
            $table->unsignedInteger('points')->default(0);
            $table->unsignedInteger('weight')->default(10);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('market_spins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained('market_accounts')->nullOnDelete();
            $table->string('who', 64); // hash of the phone number: a deleted and remade account does not spin twice
            $table->date('day');
            $table->foreignId('prize_id')->nullable()->constrained('market_prizes')->nullOnDelete();
            $table->string('label', 40);
            $table->string('kind', 10);
            $table->unsignedInteger('points')->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained('market_coupons')->nullOnDelete();
            $table->timestamps();
            $table->unique(['who', 'day']);
        });

        Schema::create('market_workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->unique()->constrained('market_accounts')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('phone', 25)->nullable();
            $table->string('trade', 20)->index();
            $table->string('city', 60);
            $table->unsignedTinyInteger('age');
            $table->unsignedTinyInteger('experience')->default(0);
            $table->string('about', 500)->nullable();
            $table->string('state', 10)->default('pending')->index(); // pending, approved, rejected
            $table->timestamps();
        });

        Schema::create('market_worker_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->constrained('market_workers')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('market_accounts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['worker_id', 'account_id']);
        });

        Schema::create('market_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained('market_accounts')->cascadeOnDelete();
            $table->string('kind', 10); // driver, store
            $table->string('name', 80);
            $table->string('phone', 25);
            $table->string('city', 60);
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('vehicle', 20)->nullable();
            $table->boolean('experienced')->default(false);
            $table->string('business', 80)->nullable();
            $table->string('business_kind', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('state', 10)->default('new')->index(); // new, contacted, accepted, rejected
            $table->timestamps();
        });

        // A wheel to start with; the owner changes it from the app's services page.
        $prizes = [['حظ أوفر', 'none', 0, 13], ['5 نقاط', 'points', 5, 24], ['حظ أوفر', 'none', 0, 13], ['توصيل مجاني', 'code', 0, 5], ['حظ أوفر', 'none', 0, 13], ['10 نقاط', 'points', 10, 14], ['حظ أوفر', 'none', 0, 13], ['20 نقطة', 'points', 20, 5]];
        foreach ($prizes as $i => [$label, $kind, $points, $weight]) {
            DB::table('market_prizes')->insert(['label' => $label, 'kind' => $kind, 'points' => $points, 'weight' => $weight, 'sort' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['market_applications', 'market_worker_reports', 'market_workers', 'market_spins', 'market_prizes', 'market_points'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('market_coupons', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_id'));
    }
};
