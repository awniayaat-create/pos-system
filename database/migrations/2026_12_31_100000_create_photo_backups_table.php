<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Photos whose original is kept in the owner's Google Drive. The site always shows its own light copy. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_backups', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();             // the light copy, on the public disk
            $table->string('original_path')->nullable();  // waits here (local disk) until it is sent; null = the light copy is all there is
            $table->string('label', 160)->nullable();
            $table->string('drive_id', 120)->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photo_backups');
    }
};
