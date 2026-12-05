<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repayment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->foreignId('ledger_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('loan_installment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('interest_paid');
            $table->unsignedBigInteger('principal_paid');
            $table->timestamp('created_at')->nullable();

            // Explicit name: the framework default would exceed MySQL's 64-character limit.
            $table->unique(['ledger_entry_id', 'loan_installment_id'], 'repayment_allocations_entry_installment_unique');
            $table->index(['group_id', 'loan_installment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repayment_allocations');
    }
};
