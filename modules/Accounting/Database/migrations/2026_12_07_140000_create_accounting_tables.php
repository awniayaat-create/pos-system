<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Accounting\Support\UnifiedChart;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 10); // asset | liability | equity | income | expense
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('key', 30)->nullable()->unique(); // what automatic entries post to (cash, sales, tax…)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Double entry: every entry's debits equal its credits. Automatic entries are unique per source.
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->date('date')->index();
            $table->string('source', 30)->nullable(); // pos_order | customer_payment | supplier_bill | supplier_payment | invoice | manual …
            $table->string('source_id', 40)->nullable();
            $table->string('memo', 200)->nullable();
            $table->foreignId('reversal_of')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['source', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts');
            $table->date('date')->index(); // the entry's, for fast ledgers
            $table->bigInteger('debit')->default(0);
            $table->bigInteger('credit')->default(0);
            $table->string('memo', 200)->nullable();
            $table->string('partner', 120)->nullable(); // customer or supplier name
            $table->index(['account_id', 'date']);
        });

        // A bank statement's lines, matched one to one with journal lines on the bank account.
        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->date('date');
            $table->string('description', 200)->nullable();
            $table->string('reference', 64)->nullable();
            $table->bigInteger('amount'); // + money in, − money out
            $table->foreignId('journal_line_id')->nullable()->unique()->constrained('journal_lines')->nullOnDelete();
            $table->timestamps();
        });

        $ids = [];
        foreach (UnifiedChart::accounts() as $a) {
            $ids[$a['code']] = DB::table('accounts')->insertGetId([
                'code' => $a['code'], 'name' => $a['name'], 'type' => $a['type'], 'key' => $a['key'],
                'parent_id' => $a['parent'] ? $ids[$a['parent']] : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
