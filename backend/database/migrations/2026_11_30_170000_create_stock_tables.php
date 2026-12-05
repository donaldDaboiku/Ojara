<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('reorder_level', 18, 4)->nullable()->after('unit_cost');
        });

        Schema::table('sale_lines', function (Blueprint $table) {
            $table->decimal('returned_quantity', 18, 4)->default(0)->after('line_cost');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
        });

        Schema::create('supplier_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->decimal('debit', 19, 4);
            $table->decimal('credit', 19, 4);
            $table->string('source_type');
            $table->string('source_id');
            $table->date('entry_date');
            $table->timestamps();
            $table->foreign(['business_id', 'supplier_id'], 'ledger_supplier_fk')
                ->references(['business_id', 'id'])->on('suppliers');
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('average_cost', 19, 4);
            $table->boolean('is_negative')->default(false);
            $table->timestamps();
            $table->unique(['business_id', 'branch_id', 'product_id']);
            $table->foreign(['business_id', 'branch_id'], 'stock_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'product_id'], 'stock_product_fk')
                ->references(['business_id', 'id'])->on('products');
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->date('entry_date');
            $table->decimal('goods_total', 19, 4);
            $table->decimal('transport', 19, 4);
            $table->decimal('paid', 19, 4);
            $table->string('tender', 10);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
            $table->foreign(['business_id', 'branch_id'], 'purchases_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'supplier_id'], 'purchases_supplier_fk')
                ->references(['business_id', 'id'])->on('suppliers');
            $table->foreign(['business_id', 'journal_entry_id'], 'purchases_entry_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_cost', 19, 4);
            $table->decimal('line_total', 19, 4);
            $table->decimal('allocated_transport', 19, 4);
            $table->timestamps();
            $table->foreign(['business_id', 'purchase_id'], 'purchase_lines_purchase_fk')
                ->references(['business_id', 'id'])->on('purchases');
            $table->foreign(['business_id', 'product_id'], 'purchase_lines_product_fk')
                ->references(['business_id', 'id'])->on('products');
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('supplier_id');
            $table->date('entry_date');
            $table->decimal('amount', 19, 4);
            $table->string('tender', 10);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->foreign(['business_id', 'branch_id'], 'supplier_payments_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'supplier_id'], 'supplier_payments_supplier_fk')
                ->references(['business_id', 'id'])->on('suppliers');
            $table->foreign(['business_id', 'journal_entry_id'], 'supplier_payments_entry_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->date('entry_date');
            $table->decimal('quantity', 18, 4);
            $table->decimal('sell_total', 19, 4);
            $table->decimal('cost_total', 19, 4);
            $table->string('tender', 10);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->foreign(['business_id', 'sale_id'], 'returns_sale_fk')
                ->references(['business_id', 'id'])->on('sales');
            $table->foreign(['business_id', 'product_id'], 'returns_product_fk')
                ->references(['business_id', 'id'])->on('products');
        });

        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('product_id');
            $table->date('entry_date');
            $table->decimal('counted', 18, 4);
            $table->decimal('previous', 18, 4);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->foreign(['business_id', 'branch_id'], 'stocktakes_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'product_id'], 'stocktakes_product_fk')
                ->references(['business_id', 'id'])->on('products');
        });

        DB::statement('alter table supplier_ledger_entries add constraint supplier_ledger_one_side check ((debit > 0 and credit = 0) or (credit > 0 and debit = 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktakes');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_lines');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('supplier_ledger_entries');
        Schema::dropIfExists('suppliers');
        Schema::table('sale_lines', function (Blueprint $table) {
            $table->dropColumn('returned_quantity');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('reorder_level');
        });
    }
};
