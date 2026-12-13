<?php

namespace Tests\Feature;

use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Semestre;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrudOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_student_profile_is_readable_and_students_with_grades_cannot_be_deleted(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $etudiant = Etudiant::whereHas('notes')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('etudiants.show', $etudiant))
            ->assertOk()
            ->assertSee($etudiant->matricule)
            ->assertSee('Historique des notes');

        $this->delete(route('etudiants.destroy', $etudiant))
            ->assertSessionHas('erreur');

        $this->assertDatabaseHas('etudiants', ['id' => $etudiant->id]);
        $this->assertDatabaseHas('notes', ['etudiant_id' => $etudiant->id]);
    }

    public function test_academic_entities_can_be_updated_and_parent_deletion_is_blocked(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $departement = Departement::create(['code' => 'TEST', 'nom' => 'Département test']);

        $this->actingAs($admin)
            ->get(route('organisation.elements.edit', ['departement', $departement->id]))
            ->assertOk()
            ->assertSee('Modifier le département');

        $this->put(route('organisation.elements.update', ['departement', $departement->id]), [
            'code' => 'TEST',
            'nom' => 'Département modifié',
            'description' => 'Description mise à jour',
            'chef_id' => null,
        ])->assertRedirect(route('organisation.index'));

        $this->assertDatabaseHas('departements', [
            'id' => $departement->id,
            'nom' => 'Département modifié',
            'description' => 'Description mise à jour',
        ]);

        $filiere = Filiere::create([
            'departement_id' => $departement->id,
            'code' => 'TST',
            'nom' => 'Filière test',
        ]);

        $this->delete(route('organisation.destroy', ['departement', $departement->id]))
            ->assertSessionHas('erreur');

        $this->assertDatabaseHas('departements', ['id' => $departement->id]);
        $this->assertDatabaseHas('filieres', ['id' => $filiere->id]);

        $niveau = Niveau::whereHas('etudiants')->firstOrFail();
        $autreFiliere = Filiere::where('id', '!=', $niveau->filiere_id)->first();
        if (! $autreFiliere) {
            $autreFiliere = Filiere::create([
                'departement_id' => $departement->id,
                'code' => 'TST2',
                'nom' => 'Deuxième filière test',
            ]);
        }

        $this->put(route('organisation.elements.update', ['niveau', $niveau->id]), [
            'filiere_id' => $autreFiliere->id,
            'code' => $niveau->code,
            'libelle' => $niveau->libelle,
        ])->assertSessionHasErrors('parent');

        $this->assertSame($niveau->filiere_id, $niveau->fresh()->filiere_id);
    }

    public function test_filiere_niveau_semestre_and_module_complete_their_crud_cycle(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $departement = Departement::create(['code' => 'CRUD', 'nom' => 'Département CRUD']);
        $autreDepartement = Departement::create(['code' => 'CRUD2', 'nom' => 'Autre département']);

        $this->actingAs($admin)->post(route('organisation.filieres.store'), [
            'departement_id' => $departement->id,
            'code' => 'CRUD-F',
            'nom' => 'Filière CRUD',
        ])->assertSessionHasNoErrors();
        $filiere = Filiere::where('code', 'CRUD-F')->firstOrFail();

        $this->put(route('organisation.elements.update', ['filiere', $filiere->id]), [
            'departement_id' => $departement->id,
            'code' => 'CRUD-F',
            'nom' => 'Filière modifiée',
            'responsable_id' => null,
        ])->assertRedirect(route('organisation.index'));

        $this->actingAs($admin)->post(route('organisation.niveaux.store'), [
            'filiere_id' => $filiere->id,
            'code' => 'N1',
            'libelle' => 'Niveau test 1',
        ])->assertSessionHasNoErrors();
        $niveau = Niveau::where('filiere_id', $filiere->id)->firstOrFail();

        $this->put(route('organisation.elements.update', ['niveau', $niveau->id]), [
            'filiere_id' => $filiere->id,
            'code' => 'N1',
            'libelle' => 'Niveau modifié',
        ])->assertRedirect(route('organisation.index'));

        $this->actingAs($admin)->post(route('organisation.semestres.store'), [
            'niveau_id' => $niveau->id,
            'code' => 'S1',
            'libelle' => 'Semestre test 1',
        ])->assertSessionHasNoErrors();
        $semestre = Semestre::where('niveau_id', $niveau->id)->firstOrFail();

        $this->put(route('organisation.elements.update', ['semestre', $semestre->id]), [
            'niveau_id' => $niveau->id,
            'code' => 'S1',
            'libelle' => 'Semestre modifié',
        ])->assertRedirect(route('organisation.index'));

        $moduleData = [
            'code' => 'CRUD-M',
            'intitule' => 'Module CRUD',
            'filiere_id' => $filiere->id,
            'semestre_id' => $semestre->id,
            'coefficient' => 1,
            'credits' => 3,
            'statut' => 'actif',
        ];
        $this->actingAs($admin)->post(route('organisation.modules.store'), $moduleData)->assertSessionHasNoErrors();
        $module = Module::where('code', 'CRUD-M')->firstOrFail();

        $this->get(route('organisation.modules.edit', $module))->assertOk();
        $this->put(route('organisation.modules.update', $module), $moduleData + ['cloture' => false])
            ->assertRedirect(route('organisation.index'));

        $autreFiliere = Filiere::create([
            'departement_id' => $autreDepartement->id,
            'code' => 'CRUD-A',
            'nom' => 'Filière incompatible',
        ]);
        $autreNiveau = Niveau::create(['filiere_id' => $autreFiliere->id, 'code' => 'N1', 'libelle' => 'Niveau autre']);
        $autreSemestre = Semestre::create(['niveau_id' => $autreNiveau->id, 'code' => 'S1', 'libelle' => 'Semestre autre']);

        $this->post(route('organisation.modules.store'), array_merge($moduleData, [
            'code' => 'CRUD-INVALIDE',
            'semestre_id' => $autreSemestre->id,
        ]))->assertSessionHasErrors('semestre_id');

        $this->delete(route('organisation.modules.destroy', $module))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['semestre', $semestre->id]))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['niveau', $niveau->id]))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['filiere', $filiere->id]))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['semestre', $autreSemestre->id]))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['niveau', $autreNiveau->id]))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['filiere', $autreFiliere->id]))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['departement', $departement->id]))->assertSessionHas('success');
        $this->delete(route('organisation.destroy', ['departement', $autreDepartement->id]))->assertSessionHas('success');

        $this->assertDatabaseMissing('modules', ['id' => $module->id]);
    }

    public function test_module_with_grade_history_is_archived_instead_of_deleted(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $module = Module::whereHas('notes')->firstOrFail();
        $noteId = Note::where('module_id', $module->id)->value('id');

        $this->actingAs($admin)
            ->delete(route('organisation.modules.destroy', $module))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('modules', ['id' => $module->id, 'statut' => 'archive']);
        $this->assertDatabaseHas('notes', ['id' => $noteId, 'module_id' => $module->id]);
    }

    public function test_user_can_be_updated_without_changing_password_and_admin_cannot_demote_self(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $enseignant = User::where('role', 'enseignant')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('utilisateurs.edit', $enseignant))
            ->assertOk()
            ->assertSee($enseignant->email);

        $this->put(route('utilisateurs.update', $enseignant), [
            'prenom' => $enseignant->prenom,
            'nom' => $enseignant->nom,
            'email' => $enseignant->email,
            'telephone' => '770000000',
            'role' => 'chef_filiere',
            'departement_id' => $enseignant->departement_id,
            'password' => '',
        ])->assertRedirect(route('utilisateurs.index'));

        $this->assertSame('chef_filiere', $enseignant->fresh()->role);
        $this->assertTrue(Hash::check('Uahb@2026', $enseignant->fresh()->password));

        $this->put(route('utilisateurs.update', $admin), [
            'prenom' => $admin->prenom,
            'nom' => $admin->nom,
            'email' => $admin->email,
            'role' => 'scolarite',
            'departement_id' => $admin->departement_id,
            'password' => '',
        ])->assertSessionHasErrors('role');

        $this->assertSame('administrateur', $admin->fresh()->role);
    }

    public function test_only_scolarite_and_administrators_can_manage_students(): void
    {
        $enseignant = User::where('role', 'enseignant')->firstOrFail();

        $this->actingAs($enseignant)
            ->get(route('etudiants.index'))
            ->assertForbidden();
    }

    public function test_technical_administrator_cannot_edit_or_validate_grades(): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();
        $note = Note::where('statut', 'soumis')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('validation.traiter'), ['ids' => [$note->id], 'action' => 'valider'])
            ->assertForbidden();

        $this->post(route('notes.store'), [
            'module_id' => $note->module_id,
            'session' => 'normale',
            'action' => 'brouillon',
            'notes' => [],
        ])->assertForbidden();

        $this->assertSame('soumis', $note->fresh()->statut);
    }

    public function test_teacher_cannot_access_or_write_to_an_unassigned_module(): void
    {
        Storage::fake('local');
        $module = Module::firstOrFail();
        $enseignant = User::create([
            'prenom' => 'Autre',
            'nom' => 'ENSEIGNANT',
            'email' => 'autre.enseignant@uahb.sn',
            'role' => 'enseignant',
            'password' => 'MotDePasse123',
            'actif' => true,
        ]);

        $this->actingAs($enseignant)
            ->get(route('notes.index', ['module_id' => $module->id]))
            ->assertNotFound();

        $this->post(route('notes.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'action' => 'brouillon',
            'notes' => [],
        ])->assertForbidden();

        $this->post(route('importation.store'), [
            'module_id' => $module->id,
            'session' => 'normale',
            'fichiers' => [UploadedFile::fake()->create('scan.pdf', 200, 'application/pdf')],
        ])->assertForbidden();

        $this->get(route('organisation.index'))->assertForbidden();
    }
}
