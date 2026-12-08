<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrator SK4MART',
                'email' => 'admin@sk4mart.local',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'is_active' => true,
            ]
        );

        User::firstOrCreate(
            ['username' => 'kasir'],
            [
                'name' => 'Kasir SK4MART',
                'email' => 'kasir@sk4mart.local',
                'password' => Hash::make('password'),
                'role' => 'kasir',
                'is_active' => true,
            ]
        );

        $categories = [
            'Makanan' => Category::firstOrCreate(
                ['name' => 'Makanan'],
                ['description' => 'Produk makanan ringan, roti, dan camilan Business Center']
            ),
            'Minuman' => Category::firstOrCreate(
                ['name' => 'Minuman'],
                ['description' => 'Minuman kemasan dingin dan siap saji']
            ),
            'Alat Tulis' => Category::firstOrCreate(
                ['name' => 'Alat Tulis'],
                ['description' => 'Perlengkapan tulis, buku, dan kebutuhan sekolah']
            ),
        ];

        $starterProducts = [
            [
                'category_id' => $categories['Makanan']->id,
                'code' => 'MKN-001',
                'name' => 'Roti Cokelat SK4MART',
                'purchase_price' => 3500,
                'selling_price' => 5000,
                'stock' => 25,
                'min_stock' => 5,
                'unit' => 'pcs',
            ],
            [
                'category_id' => $categories['Makanan']->id,
                'code' => 'MKN-002',
                'name' => 'Keripik Singkong Balado',
                'purchase_price' => 4500,
                'selling_price' => 6500,
                'stock' => 20,
                'min_stock' => 5,
                'unit' => 'bungkus',
            ],
            [
                'category_id' => $categories['Minuman']->id,
                'code' => 'MNM-001',
                'name' => 'Air Mineral 600ml',
                'purchase_price' => 2200,
                'selling_price' => 3500,
                'stock' => 48,
                'min_stock' => 10,
                'unit' => 'botol',
            ],
            [
                'category_id' => $categories['Minuman']->id,
                'code' => 'MNM-002',
                'name' => 'Teh Melati Kotak 250ml',
                'purchase_price' => 3000,
                'selling_price' => 4500,
                'stock' => 30,
                'min_stock' => 8,
                'unit' => 'kotak',
            ],
            [
                'category_id' => $categories['Alat Tulis']->id,
                'code' => 'ATK-001',
                'name' => 'Pulpen Gel Hitam 0.5mm',
                'purchase_price' => 2500,
                'selling_price' => 4000,
                'stock' => 40,
                'min_stock' => 10,
                'unit' => 'pcs',
            ],
            [
                'category_id' => $categories['Alat Tulis']->id,
                'code' => 'ATK-002',
                'name' => 'Buku Tulis 38 Lembar',
                'purchase_price' => 3200,
                'selling_price' => 5000,
                'stock' => 35,
                'min_stock' => 10,
                'unit' => 'pcs',
            ],
        ];

        foreach ($starterProducts as $productData) {
            Product::firstOrCreate(
                ['code' => $productData['code']],
                array_merge($productData, ['is_active' => true])
            );
        }

        if (StoreSetting::query()->count() === 0) {
            StoreSetting::create([
                'store_name' => 'SK4MART',
                'address' => 'Business Center TEFA Sekolah',
                'phone' => '021-0000000',
                'receipt_title' => 'SK4MART - BUSINESS CENTER',
                'receipt_footer' => 'Terima kasih telah berbelanja di SK4MART.',
                'show_logo_on_receipt' => true,
                'auto_print_receipt' => true,
                'receipt_paper_size' => '58mm',
            ]);
        }
    }
}
