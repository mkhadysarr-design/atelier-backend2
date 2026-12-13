<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ReferenceSeeder::class, // année, département, filière, niveaux
            DemoSeeder::class,      // comptes de test, modules, étudiants et notes de démonstration
        ]);
    }
}
