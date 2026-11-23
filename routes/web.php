<?php

use App\Http\Controllers\CrawlController;
use App\Http\Controllers\CrawlRunController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JobOfferController;
use App\Http\Controllers\SourceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes de l'application (interface française, sans authentification)
|--------------------------------------------------------------------------
*/

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// Gestion des sources à crawler (CRUD complet + activation + collecte immédiate).
Route::resource('sources', SourceController::class)->except(['show']);
Route::post('/sources/{source}/toggle', [SourceController::class, 'toggle'])->name('sources.toggle');
Route::post('/sources/{source}/run', [SourceController::class, 'run'])->name('sources.run');

// CRUD des offres d'emploi (URLs françaises, noms de routes offers.*).
Route::get('/offres', [JobOfferController::class, 'index'])->name('offers.index');
Route::get('/offres/create', [JobOfferController::class, 'create'])->name('offers.create');
Route::post('/offres', [JobOfferController::class, 'store'])->name('offers.store');
Route::get('/offres/{offer}', [JobOfferController::class, 'show'])->name('offers.show');
Route::get('/offres/{offer}/edit', [JobOfferController::class, 'edit'])->name('offers.edit');
Route::put('/offres/{offer}', [JobOfferController::class, 'update'])->name('offers.update');
Route::delete('/offres/{offer}', [JobOfferController::class, 'destroy'])->name('offers.destroy');
Route::post('/offres/{offer}/toggle', [JobOfferController::class, 'toggle'])->name('offers.toggle');
Route::post('/offres/{offer}/moderation', [JobOfferController::class, 'moderate'])->name('offers.moderate');

// Historique des exécutions de collecte + bouton « Lancer le crawler ».
Route::get('/collectes', [CrawlRunController::class, 'index'])->name('runs.index');
Route::get('/collectes/{run}', [CrawlRunController::class, 'show'])->name('runs.show');
Route::post('/collectes/lancer', [CrawlController::class, 'start'])->name('crawl.start');
