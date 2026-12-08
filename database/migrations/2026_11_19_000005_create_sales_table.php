<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 50)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->index();
            $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
            $table->timestamp('transaction_date');
            $table->decimal('total_amount', 12, 2);
            $table->string('status', 20)->default('pending');
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'transaction_date']);
        });

        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_total_amount_check CHECK (total_amount >= 0)');
        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_status_check CHECK (status IN ('pending', 'completed', 'cancelled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
