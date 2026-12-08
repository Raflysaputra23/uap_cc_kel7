<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->unique()->constrained('sales')->cascadeOnDelete();
            $table->string('method', 20);
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->decimal('change_amount', 12, 2)->default(0);
            $table->string('payment_status', 20)->default('pending');
            $table->string('reference_number', 100)->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash', 'qris'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_paid_check CHECK (amount_paid >= 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_change_amount_check CHECK (change_amount >= 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (payment_status IN ('pending', 'paid', 'failed', 'refunded'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
