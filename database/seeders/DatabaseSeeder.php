<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $superAdmin = User::factory()->create([
            'name' => 'Süper Admin',
            'email' => 'admin@evrenkent.test',
            'password' => bcrypt('password'),
        ]);
        $superAdmin->assignRole('super_admin');

        $editor = User::factory()->create([
            'name' => 'Ayşe Demir',
            'email' => 'editor@evrenkent.test',
            'password' => bcrypt('password'),
        ]);
        $editor->assignRole('dergi_editoru');

        $author = User::factory()->create([
            'name' => 'Ahmet Yılmaz',
            'email' => 'author@evrenkent.test',
            'password' => bcrypt('password'),
        ]);
        $author->assignRole('yazar');

        // Yayın İşleri Sorumlusu ("Admin", 12.10.2026 revizesi) — iki hesap: Süper Admin eserleri
        // birden fazla sorumluya pay edebilsin diye.
        foreach ([
            ['Selin Arslan', 'sorumlu@evrenkent.test'],
            ['Kerem Aydın', 'sorumlu2@evrenkent.test'],
        ] as [$name, $email]) {
            User::factory()->create([
                'name' => $name,
                'email' => $email,
                'password' => bcrypt('password'),
            ])->assignRole(User::ROLE_EDITORIAL);
        }

        $reader = User::factory()->create([
            'name' => 'Okur',
            'email' => 'reader@evrenkent.test',
            'password' => bcrypt('password'),
        ]);
        $reader->assignRole('okur');
    }
}
