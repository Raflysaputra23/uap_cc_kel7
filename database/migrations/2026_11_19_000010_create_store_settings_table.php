<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->string('store_name', 150)->default('SK4MART');
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('logo', 255)->nullable();
            $table->string('qris_image', 255)->nullable();
            $table->string('receipt_title', 150)->default('SK4MART - BUSINESS CENTER');
            $table->text('receipt_footer')->default('Terima kasih telah berbelanja di SK4MART.');
            $table->boolean('show_logo_on_receipt')->default(true);
            $table->boolean('auto_print_receipt')->default(true);
            $table->string('receipt_paper_size', 10)->default('58mm');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE store_settings ADD CONSTRAINT store_settings_paper_size_check CHECK (receipt_paper_size IN ('58mm', '80mm'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};
