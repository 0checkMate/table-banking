<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('principal');
            $table->string('interest_method', 20);
            $table->unsignedInteger('interest_rate_bps');
            $table->unsignedSmallInteger('term_months');
            $table->string('status', 20)->default('requested');
            $table->date('requested_on');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('disbursed_on')->nullable();
            $table->timestamps();

            $table->index(['group_id', 'status']);
            $table->index(['group_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
