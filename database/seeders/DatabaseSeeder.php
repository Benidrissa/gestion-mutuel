<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Données FICTIVES uniquement (développement, tests, démonstration).
     * Ne jamais lancer en production : php artisan db:seed refuse de tourner en production
     * sans --force, et DonneesFictivesSeeder s'arrête de lui-même.
     */
    public function run(): void
    {
        $this->call(DonneesFictivesSeeder::class);
    }
}
