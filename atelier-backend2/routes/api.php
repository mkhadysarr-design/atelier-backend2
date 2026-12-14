<?php

use App\Http\Controllers\ApiIntegrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/sie/etudiants', [ApiIntegrationController::class, 'listerEtudiantsSie'])->name('api.sie.etudiants');
    Route::post('/sie/etudiants/sync', [ApiIntegrationController::class, 'synchroniserEtudiantsSie'])->name('api.sie.sync');
    Route::get('/examens/notes', [ApiIntegrationController::class, 'exporterNotesExamens'])->name('api.examens.notes');
    Route::post('/examens/transfert', [ApiIntegrationController::class, 'transfererVersPlateformeExamens'])->name('api.examens.transfert');
});
