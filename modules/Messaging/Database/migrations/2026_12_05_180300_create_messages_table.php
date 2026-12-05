<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every WhatsApp message: opened as a link by a person, or sent by the WhatsApp Cloud API.
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->string('phone', 40);
            $table->string('kind', 20);      // receipt | debt | installment
            $table->text('body');
            $table->string('channel', 10);   // link | cloud
            $table->string('status', 10);    // opened | sent | failed
            $table->string('error')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['kind', 'customer_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
