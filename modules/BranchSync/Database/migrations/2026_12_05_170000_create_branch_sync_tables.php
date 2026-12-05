<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Head office side: the shops that report to this server.
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('token_hash', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_orders_at')->nullable();
            $table->timestamp('last_stock_at')->nullable();
            $table->unsignedInteger('pending')->default(0);   // orders the branch still has to send
            $table->unsignedBigInteger('catalog_version')->default(0);
            $table->timestamps();
        });

        Schema::create('branch_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('client_key', 64);                 // the order's id at the branch
            $table->string('number', 64);
            $table->boolean('is_refund')->default(false);
            $table->bigInteger('total');
            $table->bigInteger('tax')->default(0);
            $table->timestamp('ordered_at');
            $table->date('local_date');
            $table->json('payments');
            $table->timestamps();
            $table->unique(['branch_id', 'client_key']);
            $table->index(['local_date', 'branch_id']);
        });

        Schema::create('branch_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->date('local_date');
            $table->string('sku', 64)->nullable();
            $table->string('name');
            $table->decimal('quantity', 14, 3);
            $table->bigInteger('total');
            $table->index(['local_date', 'branch_id']);
        });

        Schema::create('branch_stock', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 64);
            $table->string('name');
            $table->decimal('quantity', 14, 3);
            $table->timestamp('updated_at')->nullable();
            $table->primary(['branch_id', 'sku']);
        });

        // Branch side: paid orders waiting to reach head office. Never deleted automatically.
        Schema::create('branch_outbox', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->json('payload');
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('error')->nullable();
            $table->timestamps();
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_outbox');
        Schema::dropIfExists('branch_stock');
        Schema::dropIfExists('branch_order_lines');
        Schema::dropIfExists('branch_orders');
        Schema::dropIfExists('branches');
    }
};
