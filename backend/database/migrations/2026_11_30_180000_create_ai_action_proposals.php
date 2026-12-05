<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_action_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('revision_of')->nullable();
            $table->string('status', 20);
            $table->string('kind', 20);
            $table->json('payload');
            $table->text('source_text');
            $table->timestamp('expires_at');
            $table->string('result_type')->nullable();
            $table->string('result_id')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'id']);
            $table->index(['business_id', 'status']);
        });

        Schema::table('ai_action_proposals', function (Blueprint $table) {
            $table->foreign(['business_id', 'revision_of'], 'proposal_revision_fk')
                ->references(['business_id', 'id'])->on('ai_action_proposals');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_action_proposals');
    }
};
