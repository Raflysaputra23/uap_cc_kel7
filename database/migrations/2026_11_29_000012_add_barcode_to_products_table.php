<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('barcode', 64)->nullable()->after('code');
        });

        DB::statement(
            'CREATE UNIQUE INDEX products_barcode_lower_unique ON products (LOWER(barcode)) WHERE barcode IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS products_barcode_lower_unique');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('barcode');
        });
    }
};
