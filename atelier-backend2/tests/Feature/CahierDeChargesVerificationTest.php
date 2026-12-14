<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Semestre;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CahierDeChargesVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_deactivated_user_cannot_continue_using_existing_session(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $enseignant = User::where('role', 'enseignant')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('utilisateurs.basculer', $enseignant))
            ->assertSessionHas('success');

        $this->assertFalse($enseignant->fresh()->actif);

        $this->actingAs($enseignant->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_uploaded_scans_are_encrypted_at_rest_and_decrypted_on_download_and_deleted_when_unused(): void
    {
        Storage::fake('local');
        $prof = User::where('role', 'enseignant')->firstOrFail();
        $module = Module::where('responsable_id', $prof->id)->firstOrFail();
        $contenuOriginal = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n";

        $fichier = UploadedFile::fake()->createWithContent('releve_notes.pdf', $contenuOriginal);

        $this->actingAs($prof)->post(route('importation.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'fichiers' => [$fichier],
        ])->assertSessionHasNoErrors();

        $feuille = FeuilleNote::where('nom_fichier', 'releve_notes.pdf')->firstOrFail();
        $this->assertTrue((bool) $feuille->chiffre);
        Storage::disk('local')->assertExists($feuille->chemin_fichier);
        $this->assertNotSame($contenuOriginal, Storage::disk('local')->get($feuille->chemin_fichier));

        $reponse = $this->actingAs($prof)->get(route('importation.fichier', $feuille));
        $reponse->assertOk();
        $this->assertSame($contenuOriginal, $reponse->getContent());

        $this->actingAs($prof)
            ->delete(route('importation.destroy', $feuille))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('feuilles_notes', ['id' => $feuille->id]);
        Storage::disk('local')->assertMissing($feuille->chemin_fichier);
    }

    public function test_partial_class_submission_skips_blank_students_and_syncs_feuille_status(): void
    {
        Storage::fake('local');
        $prof = User::where('role', 'enseignant')->firstOrFail();
        $scolarite = User::where('role', 'scolarite')->firstOrFail();
        $module = Module::where('code', 'INF-301')->firstOrFail();
        $annee = AnneeAcademique::courante();

        $etudiantNote = Etudiant::create([
            'matricule' => 'PART-01',
            'prenom' => 'Amina',
            'nom' => 'SOW',
            'niveau_id' => $module->semestre->niveau_id,
            'annee_academique_id' => $annee->id,
        ]);
        $etudiantNote->modules()->attach($module->id, ['annee_academique_id' => $annee->id]);
        $etudiantAbsent = Etudiant::create([
            'matricule' => 'PART-02',
            'prenom' => 'Mamadou',
            'nom' => 'KANE',
            'niveau_id' => $module->semestre->niveau_id,
            'annee_academique_id' => $annee->id,
        ]);
        $etudiantAbsent->modules()->attach($module->id, ['annee_academique_id' => $annee->id]);

        $this->actingAs($prof)->post(route('importation.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'fichiers' => [UploadedFile::fake()->create('scan-l3.pdf', 100, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $feuille = FeuilleNote::where('nom_fichier', 'scan-l3.pdf')->firstOrFail();

        // Soumission avec toutes les lignes vides refusée
        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'action' => 'soumettre',
            'feuille_note_id' => $feuille->id,
            'notes' => [
                $etudiantAbsent->id => ['devoir' => '', 'tp' => '', 'cc' => '', 'examen' => ''],
            ],
        ])->assertSessionHasErrors('notes');

        // Soumission partielle : 1 étudiant noté, 1 étudiant laissé vide
        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'action' => 'soumettre',
            'feuille_note_id' => $feuille->id,
            'notes' => [
                $etudiantNote->id => ['devoir' => '15', 'tp' => '13', 'cc' => '', 'examen' => '16'],
                $etudiantAbsent->id => ['devoir' => '', 'tp' => '', 'cc' => '', 'examen' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $note = Note::where('etudiant_id', $etudiantNote->id)->where('module_id', $module->id)->firstOrFail();
        $this->assertSame('soumis', $note->statut);
        $this->assertDatabaseMissing('notes', ['etudiant_id' => $etudiantAbsent->id, 'module_id' => $module->id]);
        $this->assertSame('soumis', $feuille->fresh()->statut);

        // Suppression du scan refusée car lié à une note
        $this->actingAs($prof)->delete(route('importation.destroy', $feuille))->assertSessionHas('erreur');

        // Validation puis verrouillage synchronisent le statut de la feuille scannée
        $this->actingAs($scolarite)->post(route('validation.traiter'), ['ids' => [$note->id], 'action' => 'valider']);
        $this->assertSame('valide', $feuille->fresh()->statut);

        $this->actingAs($scolarite)->post(route('validation.traiter'), ['ids' => [$note->id], 'action' => 'verrouiller']);
        $this->assertSame('verrouille', $feuille->fresh()->statut);
    }

    public function test_rejected_grade_can_be_corrected_and_resubmitted_and_clears_motif(): void
    {
        $prof = User::where('role', 'enseignant')->firstOrFail();
        $chef = User::where('role', 'chef_filiere')->firstOrFail();
        $module = Module::where('code', 'INF-301')->firstOrFail();
        $annee = AnneeAcademique::courante();

        $etudiant = Etudiant::create([
            'matricule' => 'REJ-01',
            'prenom' => 'Binta',
            'nom' => 'DIAGNE',
            'niveau_id' => $module->semestre->niveau_id,
            'annee_academique_id' => $annee->id,
        ]);
        $etudiant->modules()->attach($module->id, ['annee_academique_id' => $annee->id]);

        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'action' => 'soumettre',
            'notes' => [$etudiant->id => ['devoir' => '10', 'tp' => '12', 'cc' => '', 'examen' => '08']],
        ])->assertSessionHasNoErrors();

        $note = Note::where('etudiant_id', $etudiant->id)->firstOrFail();

        $this->actingAs($chef)->post(route('validation.traiter'), [
            'ids' => [$note->id],
            'action' => 'rejeter',
            'motif' => 'Erreur de report sur examen',
        ])->assertSessionHas('success');

        $this->assertSame('rejete', $note->fresh()->statut);
        $this->assertSame('Erreur de report sur examen', $note->fresh()->motif_rejet);

        $this->actingAs($prof)->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'action' => 'soumettre',
            'notes' => [$etudiant->id => ['devoir' => '10', 'tp' => '12', 'cc' => '', 'examen' => '14']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('soumis', $note->fresh()->statut);
        $this->assertNull($note->fresh()->motif_rejet);

        $this->actingAs($chef)->post(route('validation.traiter'), [
            'ids' => [$note->id],
            'action' => 'valider',
        ])->assertSessionHas('success');

        $this->assertSame('valide', $note->fresh()->statut);
    }

    public function test_student_and_module_structural_parent_cannot_change_when_grades_exist(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $etudiant = Etudiant::whereHas('notes')->firstOrFail();
        $autreNiveau = Niveau::where('id', '!=', $etudiant->niveau_id)->firstOrFail();

        $this->actingAs($admin)->put(route('etudiants.update', $etudiant), [
            'matricule' => $etudiant->matricule,
            'prenom' => $etudiant->prenom,
            'nom' => $etudiant->nom,
            'email' => $etudiant->email,
            'niveau_id' => $autreNiveau->id,
            'annee_academique_id' => $etudiant->annee_academique_id,
        ])->assertSessionHasErrors('niveau_id');

        $module = Module::whereHas('notes')->firstOrFail();
        $autreSemestre = Semestre::where('id', '!=', $module->semestre_id)->firstOrFail();

        $this->actingAs($admin)->put(route('organisation.modules.update', $module), [
            'code' => $module->code,
            'intitule' => $module->intitule,
            'filiere_id' => $module->filiere_id,
            'semestre_id' => $autreSemestre->id,
            'coefficient' => $module->coefficient,
            'credits' => $module->credits,
            'statut' => $module->statut,
        ])->assertSessionHasErrors('semestre_id');
    }

    public function test_role_scoping_for_chef_filiere_and_enseignant_on_organisation_and_exports(): void
    {
        $chef = User::where('role', 'chef_filiere')->firstOrFail();
        $enseignant = User::where('role', 'enseignant')->firstOrFail();
        $departement = Departement::firstOrFail();

        $autreFiliere = Filiere::create([
            'departement_id' => $departement->id,
            'code' => 'RES',
            'nom' => 'Réseaux',
        ]);
        $autreNiveau = Niveau::create(['filiere_id' => $autreFiliere->id, 'code' => 'L1', 'libelle' => 'Licence 1 Réseaux']);
        $autreSemestre = Semestre::create(['niveau_id' => $autreNiveau->id, 'code' => 'S1', 'libelle' => 'Semestre 1']);
        $autreModule = Module::create([
            'code' => 'RES-101',
            'intitule' => 'Introduction Réseaux',
            'filiere_id' => $autreFiliere->id,
            'semestre_id' => $autreSemestre->id,
            'coefficient' => 2,
            'credits' => 4,
            'statut' => 'actif',
        ]);

        // Enseignant interdit d'exports
        $this->actingAs($enseignant)->get(route('exports.index'))->assertForbidden();
        $this->actingAs($enseignant)->get(route('exports.csv', ['semestre_id' => $autreSemestre->id]))->assertForbidden();

        // Chef de filière interdit sur les départements et sur une filière qui n'est pas la sienne
        $this->actingAs($chef)->post(route('organisation.departements.store'), ['code' => 'BIO', 'nom' => 'Biologie'])->assertForbidden();
        $this->actingAs($chef)->get(route('organisation.modules.edit', $autreModule))->assertForbidden();
        $this->actingAs($chef)->get(route('exports.pv', ['semestre_id' => $autreSemestre->id]))->assertForbidden();

        // Chef de filière autorisé sur sa propre filière
        $s5 = Semestre::where('code', 'S5')->firstOrFail();
        $this->actingAs($chef)->get(route('exports.pv', ['semestre_id' => $s5->id]))->assertOk();
    }

    public function test_bulletin_rejects_student_not_in_semester_level_and_dashboard_works_for_every_role(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $s5 = Semestre::where('code', 'S5')->firstOrFail();
        $l1 = Niveau::where('code', 'L1')->firstOrFail();
        $annee = AnneeAcademique::courante();

        $etudiantL1 = Etudiant::create([
            'matricule' => 'L1-001',
            'prenom' => 'Moussa',
            'nom' => 'DIENG',
            'niveau_id' => $l1->id,
            'annee_academique_id' => $annee->id,
        ]);

        $this->actingAs($admin)
            ->get(route('exports.bulletins', ['semestre_id' => $s5->id, 'etudiant_id' => $etudiantL1->id]))
            ->assertSessionHas('erreur');

        foreach (['administrateur', 'scolarite', 'chef_filiere', 'enseignant'] as $role) {
            $user = User::where('role', $role)->firstOrFail();
            $this->actingAs($user)->get(route('dashboard'))->assertOk();
        }

        // Déconnexion visiteur sans erreur
        $this->post('/logout')->assertRedirect(route('login'));
    }
}
