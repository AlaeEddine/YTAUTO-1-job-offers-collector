<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Planification des commandes
|--------------------------------------------------------------------------
| Collecte automatique planifiée : toutes les 15 minutes, la commande
| --due relance uniquement les sources actives dont la fréquence
| de collecte est échue (chaque source garde sa propre cadence).
| Activez le scheduler côté système :
|   * * * * * cd /chemin/vers/le/projet && php artisan schedule:run >> /dev/null 2>&1
*/

Schedule::command('crawler:run --due')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Les offres complètes alimentent le pipeline sans revue manuelle ;
// les incomplètes restent en attente pour modération humaine.
Schedule::command('offers:auto-moderate')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->runInBackground();
