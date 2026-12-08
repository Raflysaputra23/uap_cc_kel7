<?php

namespace Database\Seeders;

use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CleanProductionSeeder extends Seeder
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

        if (StoreSetting::query()->count() === 0) {
            StoreSetting::create([
                'store_name' => 'SK4MART',
                'address' => '',
                'phone' => '',
                'receipt_title' => 'SK4MART',
                'receipt_footer' => 'Terima kasih telah berbelanja di SK4MART.',
                'show_logo_on_receipt' => true,
                'auto_print_receipt' => true,
                'receipt_paper_size' => '58mm',
            ]);
        }
    }
}
