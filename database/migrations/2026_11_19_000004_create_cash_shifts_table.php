<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('opening_cash', 12, 2);
            $table->decimal('closing_cash', 12, 2)->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->string('status', 20)->default('open');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        DB::statement('ALTER TABLE cash_shifts ADD CONSTRAINT cash_shifts_opening_cash_check CHECK (opening_cash >= 0)');
        DB::statement('ALTER TABLE cash_shifts ADD CONSTRAINT cash_shifts_closing_cash_check CHECK (closing_cash IS NULL OR closing_cash >= 0)');
        DB::statement("ALTER TABLE cash_shifts ADD CONSTRAINT cash_shifts_status_check CHECK (status IN ('open', 'closed'))");
        DB::statement("CREATE UNIQUE INDEX cash_shifts_one_open_per_user ON cash_shifts (user_id) WHERE status = 'open'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS cash_shifts_one_open_per_user');
        Schema::dropIfExists('cash_shifts');
    }
};
