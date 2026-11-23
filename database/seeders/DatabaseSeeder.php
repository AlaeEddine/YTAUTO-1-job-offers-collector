<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Sources de démonstration :
     *  - une source LOCALE (site de démonstration servi par le projet)
     *    pour tester immédiatement le crawler de bout en bout ;
     *  - deux configurations d'exemple de sites réels marocains,
     *    désactivées, à vérifier et adapter avant activation.
     */
    public function run(): void
    {
        $this->call([
            DemoSourceSeeder::class,
            ExampleSourcesSeeder::class,
        ]);
    }
}
