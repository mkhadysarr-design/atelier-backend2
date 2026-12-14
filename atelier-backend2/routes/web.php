<?php

use App\Http\Controllers\AnalyseIaController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EtudiantController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportationController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\ParametresController;
use App\Http\Controllers\PortailScolariteController;
use App\Http\Controllers\RechercheController;
use App\Http\Controllers\UtilisateurController;
use App\Http\Controllers\ValidationController;
use Illuminate\Support\Facades\Route;

// Connexion
Route::get('/login', [AuthController::class, 'formulaire'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'connexion'])->middleware('guest');
Route::get('/login/2fa', [AuthController::class, 'formulaire2fa'])->name('login.2fa')->middleware('guest');
Route::post('/login/2fa', [AuthController::class, 'verifier2fa'])->middleware('guest');
Route::post('/logout', [AuthController::class, 'deconnexion'])->name('logout');

// Toutes les pages suivantes demandent d'être connecté et actif
Route::middleware(['auth', 'actif'])->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/tableau-de-bord', DashboardController::class)->name('dashboard');
    Route::get('/recherche', RechercheController::class)->name('recherche');

    // Étudiants : gestion réservée à l'administration et à la scolarité.
    Route::middleware('role:administrateur,scolarite')->group(function () {
        Route::resource('etudiants', EtudiantController::class);
    });

    // Profil, avatar, signature, 2FA, sessions et export RGPD
    Route::get('/parametres', [ParametresController::class, 'edit'])->name('parametres');
    Route::put('/parametres', [ParametresController::class, 'update'])->name('parametres.update');
    Route::put('/parametres/mot-de-passe', [ParametresController::class, 'motDePasse'])->name('parametres.password');
    Route::post('/parametres/avatar', [ParametresController::class, 'avatar'])->name('parametres.avatar');
    Route::get('/parametres/avatar/{utilisateur}', [ParametresController::class, 'afficherAvatar'])->name('parametres.avatar.show');
    Route::post('/parametres/signature', [ParametresController::class, 'signature'])->name('parametres.signature');
    Route::get('/parametres/signature/{utilisateur}', [ParametresController::class, 'afficherSignature'])->name('parametres.signature.show');
    Route::put('/parametres/2fa', [ParametresController::class, 'twoFactor'])->name('parametres.2fa');
    Route::delete('/parametres/sessions', [ParametresController::class, 'deconnecterSessions'])->name('parametres.sessions');
    Route::get('/parametres/rgpd/exporter', [ParametresController::class, 'exporterDonneesRgpd'])->name('parametres.rgpd');

    // Organisation académique, années académiques & documents associés
    Route::middleware('role:administrateur,scolarite,chef_filiere')->group(function () {
        Route::get('/organisation', [OrganisationController::class, 'index'])->name('organisation.index');
        Route::post('/organisation/modules', [OrganisationController::class, 'storeModule'])->name('organisation.modules.store');
        Route::post('/organisation/modules/importer-csv', [OrganisationController::class, 'importerCsv'])->name('organisation.modules.import_csv');
        Route::get('/organisation/modules/{module}/modifier', [OrganisationController::class, 'editModule'])->name('organisation.modules.edit');
        Route::put('/organisation/modules/{module}', [OrganisationController::class, 'updateModule'])->name('organisation.modules.update');
        Route::patch('/organisation/modules/{module}/cloturer', [OrganisationController::class, 'cloturerModule'])->name('organisation.modules.cloturer');
        Route::delete('/organisation/modules/{module}', [OrganisationController::class, 'destroyModule'])->name('organisation.modules.destroy');
        Route::post('/organisation/documents', [OrganisationController::class, 'storeDocument'])->name('organisation.documents.store');
        Route::get('/organisation/documents/{document}', [OrganisationController::class, 'downloadDocument'])->name('organisation.documents.download');
        Route::delete('/organisation/documents/{document}', [OrganisationController::class, 'destroyDocument'])->name('organisation.documents.destroy');
        Route::get('/organisation/{type}/{id}/modifier', [OrganisationController::class, 'editElement'])
            ->whereIn('type', ['departement', 'filiere', 'niveau', 'semestre'])
            ->whereNumber('id')->name('organisation.elements.edit');
        Route::put('/organisation/{type}/{id}', [OrganisationController::class, 'updateElement'])
            ->whereIn('type', ['departement', 'filiere', 'niveau', 'semestre'])
            ->whereNumber('id')->name('organisation.elements.update');
        Route::post('/organisation/departements', [OrganisationController::class, 'storeDepartement'])->name('organisation.departements.store');
        Route::post('/organisation/filieres', [OrganisationController::class, 'storeFiliere'])->name('organisation.filieres.store');
        Route::post('/organisation/niveaux', [OrganisationController::class, 'storeNiveau'])->name('organisation.niveaux.store');
        Route::post('/organisation/semestres', [OrganisationController::class, 'storeSemestre'])->name('organisation.semestres.store');
        Route::delete('/organisation/{type}/{id}', [OrganisationController::class, 'destroyElement'])
            ->whereIn('type', ['departement', 'filiere', 'niveau', 'semestre'])
            ->whereNumber('id')->name('organisation.destroy');

        Route::post('/organisation/annees', [OrganisationController::class, 'storeAnnee'])->name('organisation.annees.store');
        Route::patch('/organisation/annees/{annee}/activer', [OrganisationController::class, 'activerAnnee'])->name('organisation.annees.activer');
        Route::patch('/organisation/annees/{annee}/archiver', [OrganisationController::class, 'archiverAnnee'])->name('organisation.annees.archiver');

        // Portail Scolarité / Département
        Route::get('/scolarite', PortailScolariteController::class)->name('scolarite.index');

        // Archives par année académique
        Route::get('/archives', [ArchiveController::class, 'index'])->name('archives.index');
    });

    // Consultation des scans, assistant OCR et des notes selon le périmètre du compte.
    Route::middleware('role:administrateur,enseignant,scolarite,chef_filiere')->group(function () {
        Route::get('/importation', [ImportationController::class, 'index'])->name('importation.index');
        Route::get('/importation/{feuille}/ocr', [ImportationController::class, 'assistantOcr'])->name('importation.ocr.assistant');
        Route::get('/notes', [NoteController::class, 'index'])->name('notes.index');
        Route::get('/importation/{feuille}/fichier', [ImportationController::class, 'fichier'])->name('importation.fichier');
        Route::get('/analyses-ia', AnalyseIaController::class)->name('analyses.index');
    });
    Route::middleware('role:enseignant,scolarite')->group(function () {
        Route::post('/importation', [ImportationController::class, 'store'])->name('importation.store');
        Route::post('/importation/{feuille}/ocr', [ImportationController::class, 'ocr'])->name('importation.ocr');
        Route::post('/importation/{feuille}/analyser', [ImportationController::class, 'analyserOcr'])->name('importation.ocr.analyser');
        Route::post('/importation/{feuille}/appliquer', [ImportationController::class, 'appliquerOcr'])->name('importation.ocr.appliquer');
        Route::delete('/importation/{feuille}', [ImportationController::class, 'destroy'])->name('importation.destroy');
        Route::post('/notes', [NoteController::class, 'store'])->name('notes.store');
    });

    // Validation, bulletins et exports
    Route::middleware('role:administrateur,enseignant,scolarite,chef_filiere')->group(function () {
        Route::get('/validation', [ValidationController::class, 'index'])->name('validation.index');
        Route::post('/validation', [ValidationController::class, 'traiter'])->name('validation.traiter');
        Route::patch('/validation/{note}', [ValidationController::class, 'rectifier'])->name('validation.rectifier');
    });

    Route::middleware('role:administrateur,scolarite,chef_filiere')->group(function () {
        Route::get('/exports', [ExportController::class, 'index'])->name('exports.index');
        Route::get('/exports/generer', [ExportController::class, 'generer'])->name('exports.generer');
        Route::get('/exports/bulletins', [ExportController::class, 'bulletins'])->name('exports.bulletins');
        Route::get('/exports/pv', [ExportController::class, 'pv'])->name('exports.pv');
        Route::get('/exports/liste-etudiants', [ExportController::class, 'listeEtudiants'])->name('exports.liste');
        Route::get('/exports/rapport', [ExportController::class, 'rapportStatistique'])->name('exports.rapport');
        Route::get('/exports/csv', [ExportController::class, 'csv'])->name('exports.csv');
        Route::get('/exports/xlsx', [ExportController::class, 'xlsx'])->name('exports.xlsx');
    });

    // RGPD étudiants (Admin & Scolarité)
    Route::middleware('role:administrateur,scolarite')->group(function () {
        Route::get('/archives/rgpd/etudiants/{etudiant}', [ArchiveController::class, 'exporterEtudiantRgpd'])->name('archives.rgpd.etudiant');
        Route::post('/archives/rgpd/etudiants/{etudiant}/anonymiser', [ArchiveController::class, 'anonymiserEtudiantRgpd'])->name('archives.rgpd.anonymiser');
    });

    // Administration (Audit, Utilisateurs, Sauvegardes chiffrées & Rétention)
    Route::middleware('role:administrateur')->group(function () {
        Route::get('/journal', [JournalController::class, 'index'])->name('journal.index');
        Route::get('/journal/csv', [JournalController::class, 'exportCsv'])->name('journal.csv');
        Route::get('/utilisateurs', [UtilisateurController::class, 'index'])->name('utilisateurs.index');
        Route::post('/utilisateurs', [UtilisateurController::class, 'store'])->name('utilisateurs.store');
        Route::get('/utilisateurs/{utilisateur}/modifier', [UtilisateurController::class, 'edit'])->name('utilisateurs.edit');
        Route::put('/utilisateurs/{utilisateur}', [UtilisateurController::class, 'update'])->name('utilisateurs.update');
        Route::patch('/utilisateurs/{utilisateur}/basculer', [UtilisateurController::class, 'basculer'])->name('utilisateurs.basculer');

        Route::post('/archives/sauvegardes', [ArchiveController::class, 'creerSauvegarde'])->name('archives.sauvegardes.creer');
        Route::get('/archives/sauvegardes/{id}/telecharger', [ArchiveController::class, 'telechargerSauvegarde'])->name('archives.sauvegardes.telecharger');
        Route::post('/archives/retention', [ArchiveController::class, 'enregistrerRetention'])->name('archives.retention');
    });
});
