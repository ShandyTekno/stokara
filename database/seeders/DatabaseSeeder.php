<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Seeder demo dilewati di production (akun demo berkata sandi "password").');

            return;
        }

        $store = Store::factory()->create(['name' => 'Toko Sembako Stokara']);

        User::factory()->create([
            'store_id' => $store->id,
            'name' => 'Pemilik Toko',
            'email' => 'admin@stokara.com',
            'password' => 'admin123',
        ]);

        User::factory()->karyawan()->create([
            'store_id' => $store->id,
            'name' => 'Kasir Toko',
            'email' => 'karyawan@stokara.com',
            'password' => 'karyawan123',
        ]);

        $this->call(DemoCatalogSeeder::class);
    }
}
