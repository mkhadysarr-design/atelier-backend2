<?php

use App\Support\SauvegardeService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('edusecure:backup {--type=automatique}', function () {
    $sauvegarde = SauvegardeService::creerSauvegarde((string) $this->option('type'));
    $this->info("Sauvegarde chiffrée créée : {$sauvegarde->nom_fichier} ({$sauvegarde->taille} octets)");
})->purpose('Créer une sauvegarde automatique chiffrée et appliquer la politique de rétention');

Schedule::command('edusecure:backup --type=automatique')->dailyAt('02:00');
