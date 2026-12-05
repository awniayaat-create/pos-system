<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A register (cash desk): one device or screen that sells.
        Schema::create('pos_configs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 8)->unique(); // C01: prefix of the order numbers
            $table->boolean('is_active')->default(true);
            $table->string('receipt_header', 500)->nullable();
            $table->string('receipt_footer', 500)->nullable();
            $table->json('options')->nullable();
            $table->timestamps();
        });

        Schema::create('pos_config_payment_method', function (Blueprint $table) {
            $table->foreignId('pos_config_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained()->cascadeOnDelete();
            $table->primary(['pos_config_id', 'payment_method_id']);
        });

        Schema::create('pos_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_config_id')->constrained();
            $table->unsignedInteger('number'); // per register
            $table->string('state', 16)->default('opened'); // opened | closed
            $table->foreignId('opened_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->bigInteger('opening_cash')->default(0);
            $table->bigInteger('closing_cash_expected')->nullable();
            $table->bigInteger('closing_cash_counted')->nullable();
            $table->bigInteger('difference')->nullable();
            $table->string('difference_reason', 500)->nullable();
            $table->json('closing_summary')->nullable(); // Z report snapshot
            $table->timestamps();
            $table->unique(['pos_config_id', 'number']);
            $table->index(['pos_config_id', 'state']);
        });

        Schema::create('pos_cash_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_session_id')->constrained();
            $table->string('type', 8); // in | out
            $table->bigInteger('amount'); // positive
            $table->string('reason', 255);
            $table->foreignId('user_id')->constrained();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_cash_moves');
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('pos_config_payment_method');
        Schema::dropIfExists('pos_configs');
    }
};
