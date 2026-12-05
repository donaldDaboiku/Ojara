<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->timestamps();
        });

        Schema::create('business_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'user_id']);
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['business_id', 'id']);
        });

        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('currency', 3)->default('NGN');
            $table->string('timezone')->default('Africa/Lagos');
            $table->time('business_day_cutoff')->default('00:00:00');
            $table->boolean('allow_negative_stock')->default(true);
            $table->boolean('vat_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name');
            $table->string('type');
            $table->timestamps();
            $table->unique(['business_id', 'code']);
            $table->unique(['business_id', 'id']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->date('entry_date');
            $table->date('business_date');
            $table->string('source_type');
            $table->string('source_id');
            $table->foreignId('posted_by')->constrained('users');
            $table->unsignedBigInteger('reverses_entry_id')->nullable();
            $table->string('memo')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
            $table->foreign(['business_id', 'branch_id'], 'entries_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
            $table->foreign(['business_id', 'reverses_entry_id'], 'entries_reversal_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('branch_id');
            $table->decimal('debit', 19, 4);
            $table->decimal('credit', 19, 4);
            $table->string('party_type')->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
            $table->foreign(['business_id', 'journal_entry_id'], 'lines_entry_fk')
                ->references(['business_id', 'id'])->on('journal_entries');
            $table->foreign(['business_id', 'account_id'], 'lines_account_fk')
                ->references(['business_id', 'id'])->on('accounts');
            $table->foreign(['business_id', 'branch_id'], 'lines_branch_fk')
                ->references(['business_id', 'id'])->on('branches');
        });

        DB::statement('alter table journal_lines add constraint journal_lines_one_side check ((debit > 0 and credit = 0) or (credit > 0 and debit = 0))');

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key');
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'user_id', 'idempotency_key'], 'idempotency_owner_unique');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('business_settings');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('business_user');
        Schema::dropIfExists('businesses');
    }
};
