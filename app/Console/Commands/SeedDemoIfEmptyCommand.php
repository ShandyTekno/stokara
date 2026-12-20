<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\RealisticSalesDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class SeedDemoIfEmptyCommand extends Command
{
    protected $signature = 'stokara:seed-demo-if-empty';

    protected $description = 'Isi akun demo, 27 produk, dan simulasi penjualan 30 hari sekali saja jika belum ada.';

    public function handle(): int
    {
        if (User::where('email', 'admin@stokara.com')->exists()) {
            $this->info('Akun demo admin@stokara.com sudah ada. Seeder dilewati.');

            return self::SUCCESS;
        }

        $store = Store::firstOrCreate(
            ['name' => 'Toko Sembako Stokara'],
            [
                'phone' => '081234567890',
                'address' => 'Jl. ZA Pagar Alam No. 10, Bandar Lampung',
            ],
        );

        $admin = new User([
            'store_id' => $store->id,
            'name' => 'Pemilik Toko',
            'email' => 'admin@stokara.com',
            'password' => Hash::make('admin123'),
            'role' => Role::Admin,
        ]);
        $admin->email_verified_at = now();
        $admin->save();

        $karyawan = new User([
            'store_id' => $store->id,
            'name' => 'Kasir Toko',
            'email' => 'karyawan@stokara.com',
            'password' => Hash::make('karyawan123'),
            'role' => Role::Karyawan,
        ]);
        $karyawan->email_verified_at = now();
        $karyawan->save();

        $this->call(DemoCatalogSeeder::class);
        $this->call(RealisticSalesDemoSeeder::class);

        $this->info('Data demo STOKARA (akun admin, kasir, 27 produk, dan 30 hari transaksi) berhasil dibuat.');

        return self::SUCCESS;
    }
}
