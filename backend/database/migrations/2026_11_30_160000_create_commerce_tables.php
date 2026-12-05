<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('unit', 40);
            $table->decimal('sell_price', 19, 4);
            $table->decimal('unit_cost', 19, 4);
            $table->timestamps();
            $table->unique(['business_id', 'id']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
        });

        Schema::create('customer_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->decimal('debit', 19, 4);
            $table->decimal('credit', 19, 4);
            $table->string('source_type');
            $table->string('source_id');
            $table->date('entry_date');
            $table->timestamps();
            $table->foreign(['business_id', 'customer_id'], 'ledger_customer_fk')
                ->references(['business_id', 'id'])->on('customers');
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->date('entry_date');
            $table->decimal('total', 19, 4);
            $table->decimal('cost_total', 19, 4);
            $table->decimal('paid', 19, 4);
            $table->string('tender', 10);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
            $table->foreign(['business_id', 'branch_id'], 'sales_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'customer_id'], 'sales_customer_fk')
                ->references(['business_id', 'id'])->on('customers');
            $table->foreign(['business_id', 'journal_entry_id'], 'sales_entry_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 19, 4);
            $table->decimal('unit_cost', 19, 4);
            $table->decimal('line_total', 19, 4);
            $table->decimal('line_cost', 19, 4);
            $table->timestamps();
            $table->foreign(['business_id', 'sale_id'], 'sale_lines_sale_fk')
                ->references(['business_id', 'id'])->on('sales');
            $table->foreign(['business_id', 'product_id'], 'sale_lines_product_fk')
                ->references(['business_id', 'id'])->on('products');
        });

        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('customer_id');
            $table->date('entry_date');
            $table->decimal('amount', 19, 4);
            $table->decimal('applied', 19, 4);
            $table->decimal('deposit', 19, 4);
            $table->string('tender', 10);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->foreign(['business_id', 'branch_id'], 'payments_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'customer_id'], 'payments_customer_fk')
                ->references(['business_id', 'id'])->on('customers');
            $table->foreign(['business_id', 'journal_entry_id'], 'payments_entry_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('account_id');
            $table->date('entry_date');
            $table->decimal('amount', 19, 4);
            $table->string('tender', 10);
            $table->string('memo')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->foreign(['business_id', 'branch_id'], 'expenses_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'account_id'], 'expenses_account_fk')
                ->references(['business_id', 'id'])->on('accounts');
            $table->foreign(['business_id', 'journal_entry_id'], 'expenses_entry_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
        });

        Schema::create('opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->date('entry_date');
            $table->decimal('cash', 19, 4);
            $table->decimal('inventory', 19, 4);
            $table->decimal('receivables', 19, 4);
            $table->decimal('capital', 19, 4);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->foreign(['business_id', 'branch_id'], 'opening_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'journal_entry_id'], 'opening_entry_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
        });

        DB::statement('alter table customer_ledger_entries add constraint customer_ledger_one_side check ((debit > 0 and credit = 0) or (credit > 0 and debit = 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balances');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('customer_payments');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('customer_ledger_entries');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('products');
    }
};
