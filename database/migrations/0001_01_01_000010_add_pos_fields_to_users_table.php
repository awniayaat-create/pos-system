<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('cashier')->after('password')->index();
            $table->string('pin')->nullable()->after('role');
            $table->unsignedTinyInteger('pin_attempts')->default(0)->after('pin');
            $table->timestamp('pin_locked_until')->nullable()->after('pin_attempts');
            $table->boolean('is_active')->default(true)->after('pin_locked_until');
            $table->string('locale', 8)->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'pin', 'pin_attempts', 'pin_locked_until', 'is_active', 'locale']);
        });
    }
};
