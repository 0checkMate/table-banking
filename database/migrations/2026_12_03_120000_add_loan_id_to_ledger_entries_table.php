<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            // Restrict deletes: financial data is never cascaded (decision 9).
            $table->foreignId('loan_id')
                ->nullable()
                ->after('member_id')
                ->constrained('loans')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('loan_id');
        });
    }
};
