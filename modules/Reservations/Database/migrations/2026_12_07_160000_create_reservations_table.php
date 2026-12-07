<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 30)->nullable()->index();
            $table->unsignedSmallInteger('party_size')->default(2);
            $table->timestamp('starts_at')->index();
            $table->unsignedSmallInteger('duration')->default(90); // minutes
            $table->unsignedBigInteger('table_id')->nullable()->index();
            $table->string('status', 12)->default('booked'); // booked | confirmed | seated | completed | cancelled | no_show
            $table->string('source', 12)->default('phone');  // phone | walk_in | online | whatsapp
            $table->string('occasion', 60)->nullable();      // birthday, engagement, company dinner…
            $table->bigInteger('deposit')->default(0);       // عربون taken in advance
            $table->string('note', 300)->nullable();
            $table->string('token', 32)->unique();           // the customer's own link (online bookings)
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
