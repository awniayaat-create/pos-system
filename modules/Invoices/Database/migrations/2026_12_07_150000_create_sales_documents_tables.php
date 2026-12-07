<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quotations and customer (B2B) invoices, outside the till.
        Schema::create('sales_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);   // quote | invoice
            $table->string('number', 20)->nullable()->unique(); // given when sent (quote) or posted (invoice)
            $table->string('status', 12)->default('draft')->index();
            // quote: draft | sent | accepted | declined | invoiced; invoice: draft | posted | paid
            $table->unsignedBigInteger('customer_id')->index();
            $table->date('issue_date');
            $table->date('due_date')->nullable(); // valid until (quote), due (invoice)
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('discount')->default(0);
            $table->bigInteger('tax')->default(0);
            $table->bigInteger('total')->default(0);
            $table->bigInteger('paid')->default(0);
            $table->bigInteger('cost')->default(0); // of the goods delivered, when posted
            $table->text('notes')->nullable();
            $table->foreignId('quote_id')->nullable()->constrained('sales_documents')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('description', 200);
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price');
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->bigInteger('subtotal'); // after discount, before tax
            $table->bigInteger('tax');
            $table->bigInteger('total');
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('sales_document_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_document_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount');
            $table->unsignedBigInteger('payment_method_id');
            $table->date('paid_on');
            $table->string('reference', 64)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_document_payments');
        Schema::dropIfExists('sales_document_lines');
        Schema::dropIfExists('sales_documents');
    }
};
