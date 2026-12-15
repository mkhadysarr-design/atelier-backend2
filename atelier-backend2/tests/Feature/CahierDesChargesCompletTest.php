<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Document;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Module;
use App\Models\Note;
use App\Models\User;
use App\Support\OcrExtractor;
use App\Support\SauvegardeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CahierDesChargesCompletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_ocr_extraction_and_assisted_conversion_to_structured_grades(): void
    {
        Storage::fake('local');
        $prof = User::where('role', 'enseignant')->firstOrFail();
        $module = Module::where('code', 'INF-311')->firstOrFail();
        $etudiant = Etudiant::where('niveau_id', $module->semestre->niveau_id)->firstOrFail();

        $fichier = UploadedFile::fake()->create('scan_s6.png', 100, 'image/png');
        $this->actingAs($prof)->post(route('importation.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'source' => 'mobile',
            'fichiers' => [$fichier],
        ])->assertSessionHasNoErrors();

        $feuille = FeuilleNote::where('nom_fichier', 'scan_s6.png')->firstOrFail();
        $this->assertSame('mobile', $feuille->source);

        $texteOcr = "Matricule;Nom;Devoir;TP;Examen\n{$etudiant->matricule};{$etudiant->nom};14;15;16";

        $this->actingAs($prof)->post(route('importation.ocr.analyser', $feuille), [
            'texte_ocr' => $texteOcr,
        ])->assertSessionHas('success');

        $feuille->refresh();
        $this->assertSame('termine', $feuille->statut_ocr);
        $this->assertNotEmpty($feuille->donnees_ocr['lignes']);
        $this->assertSame($etudiant->id, $feuille->donnees_ocr['lignes'][0]['etudiant_id']);

        $this->actingAs($prof)->post(route('importation.ocr.appliquer', $feuille), [
            'action' => 'soumettre',
            'lignes' => [
                [
                    'etudiant_id' => $etudiant->id,
                    'devoir' => '14',
                    'tp' => '15',
                    'cc' => '',
                    'examen' => '16',
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('notes', [
            'etudiant_id' => $etudiant->id,
            'module_id' => $module->id,
            'feuille_note_id' => $feuille->id,
            'statut' => 'soumis',
            'corrige_manuellement' => 1,
        ]);
    }

    public function test_ocr_extractor_parses_students_and_flags_average_mismatch(): void
    {
        $module = Module::where('code', 'INF-301')->firstOrFail();
        $etudiant = Etudiant::where('niveau_id', $module->semestre->niveau_id)->firstOrFail();

        $texte = "Matricule;Nom;Devoir;TP;Examen;Moyenne\n{$etudiant->matricule};{$etudiant->nom};12;14;16;10.00";
        $analyse = OcrExtractor::analyserFeuille($texte, $module, AnneeAcademique::courante());

        $this->assertSame(1, $analyse['resume']['total']);
        $this->assertSame('a_verifier', $analyse['lignes'][0]['statut']);
        $this->assertNotEmpty($analyse['lignes'][0]['anomalies']);
    }

    public function test_associated_documents_are_encrypted_and_decrypted_on_download(): void
    {
        Storage::fake('local');
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $module = Module::firstOrFail();
        $contenu = 'Reglement officiel des examens 2026';

        $this->actingAs($admin)->post(route('organisation.documents.store'), [
            'cible' => 'module:'.$module->id,
            'titre' => 'Barème officiel',
            'type' => 'bareme',
            'fichier' => UploadedFile::fake()->createWithContent('bareme.pdf', $contenu),
        ])->assertSessionHas('success');

        $doc = Document::where('titre', 'Barème officiel')->firstOrFail();
        $this->assertTrue($doc->chiffre);
        $this->assertNotSame($contenu, Storage::disk('local')->get($doc->chemin_fichier));

        $reponse = $this->actingAs($admin)->get(route('organisation.documents.download', $doc));
        $reponse->assertOk();
        $this->assertSame($contenu, $reponse->getContent());
    }

    public function test_portail_scolarite_exports_rapport_and_liste_and_archives_work(): void
    {
        $scolarite = User::where('role', 'scolarite')->firstOrFail();
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $module = Module::where('code', 'INF-301')->firstOrFail();
        $s5 = $module->semestre;

        $this->actingAs($scolarite)->get(route('scolarite.index'))->assertOk();
        $this->actingAs($scolarite)->get(route('exports.rapport', ['semestre_id' => $s5->id]))->assertOk();
        $this->actingAs($scolarite)->get(route('exports.liste', ['semestre_id' => $s5->id]))->assertOk();
        $xlsx = $this->actingAs($scolarite)->get(route('exports.xlsx', ['semestre_id' => $s5->id]));
        $xlsx->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith("PK\x03\x04", $xlsx->getContent());

        $this->actingAs($scolarite)->patch(route('organisation.modules.cloturer', $module))->assertSessionHas('success');
        $this->assertTrue($module->fresh()->cloture);

        $this->actingAs($admin)->get(route('archives.index'))->assertOk();
        $this->actingAs($admin)->get(route('analyses.index', ['module_id' => $module->id]))->assertOk();
        $this->actingAs($admin)->get(route('recherche', ['departement_id' => $module->filiere->departement_id, 'session' => 'normale']))->assertOk();
    }

    public function test_encrypted_backup_rgpd_and_api_integration_work(): void
    {
        Storage::fake('local');
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $etudiant = Etudiant::firstOrFail();

        $sauvegarde = SauvegardeService::creerSauvegarde('manuelle', $admin->id, 30);
        Storage::disk('local')->assertExists($sauvegarde->chemin_fichier);
        $dechiffre = SauvegardeService::dechiffrer($sauvegarde);
        $this->assertStringContainsString($etudiant->matricule, (string) $dechiffre);

        $this->actingAs($admin)->get(route('parametres.rgpd'))->assertOk();
        $this->actingAs($admin)->get(route('archives.rgpd.etudiant', $etudiant))->assertOk();

        config(['services.edusecure.api_key' => 'test-secret-key']);
        $this->withHeader('X-API-KEY', 'test-secret-key')
            ->getJson(route('api.sie.etudiants'))
            ->assertOk()
            ->assertJsonStructure(['source', 'total', 'etudiants']);

        $this->withHeader('X-API-KEY', 'test-secret-key')
            ->postJson(route('api.examens.transfert'), ['module_code' => 'INF-301', 'session' => 'normale'])
            ->assertOk()
            ->assertJsonPath('statut', 'transfere');
    }

    public function test_api_connectors_reject_an_unconfigured_example_key(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        config(['services.edusecure.api_key' => 'change-me-in-production']);

        $this->withHeader('X-API-KEY', 'change-me-in-production')
            ->getJson(route('api.sie.etudiants'))
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'EDUSECURE_API_KEY est absente ou contient encore la valeur d’exemple. Configurez une clé secrète, puis videz le cache de configuration et redémarrez PHP.');

        $this->actingAs($admin)->get(route('analyses.index'))
            ->assertOk()
            ->assertDontSee('Connecteurs API')
            ->assertDontSee('Clé API non configurée');
    }

    public function test_student_enrollment_limits_teacher_roster_and_notes_can_be_updated_or_deleted(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $prof = User::where('role', 'enseignant')->firstOrFail();
        $module = Module::where('code', 'INF-301')->firstOrFail();
        $annee = AnneeAcademique::courante();

        $this->actingAs($admin)->get(route('etudiants.create'))
            ->assertOk()
            ->assertSee('Choisir les modules')
            ->assertSee('module_ids[]')
            ->assertSee('value="'.$annee->id.'" selected', false);

        $this->actingAs($admin)->post(route('etudiants.store'), [
            'matricule' => 'MOD-001',
            'prenom' => 'Yacine',
            'nom' => 'M BENGUE',
            'niveau_id' => $module->semestre->niveau_id,
            'annee_academique_id' => $annee->id,
            'module_ids' => [$module->id],
        ])->assertSessionHasNoErrors();

        $etudiant = Etudiant::where('matricule', 'MOD-001')->firstOrFail();
        $this->assertDatabaseHas('etudiant_module', [
            'etudiant_id' => $etudiant->id,
            'module_id' => $module->id,
            'annee_academique_id' => $annee->id,
        ]);

        $module->update(['cloture' => true]);
        $this->actingAs($admin)->get(route('etudiants.edit', $etudiant))
            ->assertOk()->assertSee('inscription historique');
        $this->actingAs($admin)->put(route('etudiants.update', $etudiant), [
            'matricule' => $etudiant->matricule,
            'prenom' => $etudiant->prenom,
            'nom' => $etudiant->nom,
            'niveau_id' => $etudiant->niveau_id,
            'annee_academique_id' => $annee->id,
            'module_ids' => [$module->id],
        ])->assertSessionHasNoErrors();
        $module->update(['cloture' => false]);

        $this->actingAs($prof)->get(route('notes.index', ['module_id' => $module->id]))
            ->assertOk()
            ->assertSee('Yacine M BENGUE')
            ->assertSee('data-module-choice="inf-301', false)
            ->assertDontSee('<select name="module_id"', false)
            ->assertSee('aria-label="Session de notes"', false);
        $autreModule = Module::where('code', 'INF-302')->firstOrFail();
        $this->actingAs($prof)->get(route('notes.index', ['module_id' => $autreModule->id]))
            ->assertOk()->assertDontSee('Yacine M BENGUE');

        $notes = [
            $etudiant->id => ['devoir' => '12', 'tp' => '13', 'cc' => '', 'examen' => '14'],
        ];
        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'action' => 'brouillon',
            'notes' => $notes,
        ])->assertSessionHasNoErrors();

        $note = Note::where('etudiant_id', $etudiant->id)->where('module_id', $module->id)->firstOrFail();
        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'action' => 'brouillon',
            'notes' => [$etudiant->id => ['devoir' => '15', 'tp' => '13', 'cc' => '', 'examen' => '14']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(15.0, (float) $note->fresh()->note_devoir);

        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'delete_note_id' => $note->id,
        ])->assertSessionHas('success');
        $this->assertDatabaseMissing('notes', ['id' => $note->id]);

        $soumise = Note::create([
            'etudiant_id' => $etudiant->id,
            'module_id' => $module->id,
            'annee_academique_id' => $annee->id,
            'session' => 'normale',
            'note_devoir' => 12,
            'note_examen' => 14,
            'statut' => 'soumis',
            'saisi_par' => $prof->id,
        ]);
        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'delete_note_id' => $soumise->id,
        ])->assertSessionHas('erreur');
        $this->assertDatabaseHas('notes', ['id' => $soumise->id]);
    }

    public function test_student_cannot_be_enrolled_in_a_module_without_an_active_teacher(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $module = Module::firstOrFail();
        $module->update(['responsable_id' => null]);

        $this->actingAs($admin)->post(route('etudiants.store'), [
            'matricule' => 'SANS-PROF-001',
            'prenom' => 'Awa',
            'nom' => 'DIOP',
            'niveau_id' => $module->semestre->niveau_id,
            'annee_academique_id' => AnneeAcademique::courante()->id,
            'module_ids' => [$module->id],
        ])->assertSessionHasErrors('module_ids');

        $this->assertDatabaseMissing('etudiants', ['matricule' => 'SANS-PROF-001']);
    }

    public function test_teacher_can_open_a_student_and_see_its_assigned_module_notes(): void
    {
        $teacher = User::create([
            'prenom' => 'Khady',
            'nom' => 'ENSEIGNANTE',
            'email' => 'khady.notes@uahb.sn',
            'role' => 'enseignant',
            'password' => 'MotDePasse123',
            'actif' => true,
        ]);
        $module = Module::where('code', 'INF-301')->firstOrFail();
        $module->update(['responsable_id' => $teacher->id]);
        $student = $module->etudiants(AnneeAcademique::courante()->id)->firstOrFail();

        $this->actingAs($teacher)->get(route('notes.index'))
            ->assertOk()
            ->assertSee($student->nom_complet)
            ->assertSee('Voir ses modules et saisir les notes')
            ->assertSee('href="'.e(route('notes.index', ['etudiant_id' => $student->id, 'session' => 'normale'])).'"', false);

        $this->actingAs($teacher)->get(route('notes.index', ['etudiant_id' => $student->id]))
            ->assertOk()
            ->assertSee($module->code)
            ->assertSee('name="notes['.$student->id.'][devoir]"', false);
    }

    public function test_teacher_can_choose_student_module_and_save_its_grade(): void
    {
        $teacher = User::create([
            'prenom' => 'Enseignant',
            'nom' => 'TEST',
            'email' => 'enseignant.modules@uahb.sn',
            'role' => 'enseignant',
            'password' => 'MotDePasse123',
            'actif' => true,
        ]);
        $annee = AnneeAcademique::courante();
        $modules = Module::whereIn('code', ['INF-301', 'INF-302'])->orderBy('code')->get();
        $modules->each(fn (Module $module) => $module->update(['responsable_id' => $teacher->id]));
        $student = Etudiant::create([
            'matricule' => 'MULTI-MOD-001',
            'prenom' => 'Awa',
            'nom' => 'DIOP',
            'niveau_id' => $modules->first()->semestre->niveau_id,
            'annee_academique_id' => $annee->id,
        ]);
        $student->modules()->attach($modules->mapWithKeys(fn (Module $module) => [
            $module->id => ['annee_academique_id' => $annee->id],
        ])->all());

        $this->actingAs($teacher)->get(route('notes.index'))
            ->assertOk()
            ->assertSee($student->nom_complet);

        $this->actingAs($teacher)->get(route('notes.index', ['etudiant_id' => $student->id]))
            ->assertOk()
            ->assertSee($modules[0]->code)
            ->assertSee($modules[1]->code)
            ->assertSee('name="notes['.$student->id.'][devoir]"', false)
            ->assertSee('name="module_id" value="'.$modules[0]->id.'"', false)
            ->assertSee('name="module_id" value="'.$modules[1]->id.'"', false);

        $this->actingAs($teacher)->post(route('notes.store'), [
            'module_id' => $modules[1]->id,
            'session' => 'normale',
            'return_to_etudiant_id' => $student->id,
            'action' => 'brouillon',
            'notes' => [$student->id => ['devoir' => '12', 'tp' => '13', 'cc' => '', 'examen' => '14']],
        ])->assertRedirect(route('notes.index', ['etudiant_id' => $student->id, 'session' => 'normale']));

        $this->assertDatabaseHas('notes', [
            'etudiant_id' => $student->id,
            'module_id' => $modules[1]->id,
            'note_devoir' => 12,
            'statut' => 'brouillon',
        ]);
    }

    public function test_normal_low_grade_requires_retake_and_bulletin_handles_missing_module_grades(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $teacher = User::where('role', 'enseignant')->firstOrFail();
        $chef = User::where('role', 'chef_filiere')->firstOrFail();
        $module = Module::where('code', 'INF-301')->firstOrFail();
        $annee = AnneeAcademique::courante();
        $etudiant = Etudiant::create([
            'matricule' => 'RAT-001',
            'prenom' => 'Awa',
            'nom' => 'DIOP',
            'niveau_id' => $module->semestre->niveau_id,
            'annee_academique_id' => $annee->id,
        ]);
        $etudiant->modules()->attach($module->id, ['annee_academique_id' => $annee->id]);

        $normal = Note::create([
            'etudiant_id' => $etudiant->id,
            'module_id' => $module->id,
            'annee_academique_id' => $annee->id,
            'session' => 'normale',
            'note_devoir' => 6,
            'note_examen' => 6,
            'statut' => 'soumis',
            'saisi_par' => $teacher->id,
        ]);

        $this->actingAs($chef)->get(route('validation.index'))
            ->assertOk()->assertSee('Rattrapage requis');
        $this->actingAs($chef)->post(route('validation.traiter'), [
            'ids' => [$normal->id],
            'action' => 'valider',
        ])->assertSessionHasErrors('ids');
        $this->assertSame('soumis', $normal->fresh()->statut);

        $exactementDix = Note::create([
            'etudiant_id' => $etudiant->id,
            'module_id' => Module::where('code', 'INF-302')->firstOrFail()->id,
            'annee_academique_id' => $annee->id,
            'session' => 'normale',
            'note_devoir' => 10,
            'note_examen' => 10,
            'statut' => 'soumis',
            'saisi_par' => $teacher->id,
        ]);
        $this->actingAs($chef)->post(route('validation.traiter'), [
            'ids' => [$exactementDix->id],
            'action' => 'valider',
        ])->assertSessionHas('success');
        $this->assertSame('valide', $exactementDix->fresh()->statut);

        $rattrapage = Note::create([
            'etudiant_id' => $etudiant->id,
            'module_id' => $module->id,
            'annee_academique_id' => $annee->id,
            'session' => 'rattrapage',
            'note_devoir' => 8,
            'note_examen' => 8,
            'statut' => 'soumis',
            'saisi_par' => $teacher->id,
        ]);
        $this->actingAs($chef)->post(route('validation.traiter'), [
            'ids' => [$rattrapage->id],
            'action' => 'valider',
        ])->assertSessionHas('success');
        $this->assertSame('valide', $rattrapage->fresh()->statut);

        $this->actingAs($admin)
            ->get(route('exports.bulletins', [
                'semestre_id' => $module->semestre_id,
                'etudiant_id' => $etudiant->id,
            ]))->assertOk()->assertSee('BULLETIN DE NOTES');

        $this->actingAs($admin)
            ->get(route('exports.pv', ['semestre_id' => $module->semestre_id]))
            ->assertOk()->assertSee('PROCÈS-VERBAL');
    }
}
