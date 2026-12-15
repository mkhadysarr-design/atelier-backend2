<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Module;
use App\Models\Niveau;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EtudiantController extends Controller
{
    // Liste avec recherche et filtre par niveau
    public function index(Request $request)
    {
        $request->validate([
            'recherche' => 'nullable|string|max:100',
            'niveau_id' => 'nullable|integer|exists:niveaux,id',
        ]);

        $etudiants = Etudiant::with('niveau', 'annee')
            ->when($request->recherche, function ($q, $r) {
                $echappe = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $r);
                $q->where(fn ($q) => $q->where('matricule', 'like', "%$echappe%")
                    ->orWhere('nom', 'like', "%$echappe%")
                    ->orWhere('prenom', 'like', "%$echappe%"));
            })
            ->when($request->niveau_id, fn ($q, $n) => $q->where('niveau_id', $n))
            ->orderBy('nom')->orderBy('prenom')
            ->paginate(15)->withQueryString();

        $niveaux = Niveau::orderBy('libelle')->get();

        return view('etudiants.index', compact('etudiants', 'niveaux'));
    }

    public function create()
    {
        return view('etudiants.create', $this->listes() + [
            'etudiant' => new Etudiant([
                'annee_academique_id' => AnneeAcademique::courante()?->id,
            ]),
            'modulesInscrits' => [],
        ]);
    }

    public function show(Etudiant $etudiant)
    {
        $etudiant->load(['niveau.filiere', 'annee', 'notes.module.semestre', 'notes', 'modules.semestre']);

        return view('etudiants.show', compact('etudiant'));
    }

    public function store(Request $request)
    {
        $donnees = $request->validate($this->regles());
        $moduleIds = array_map('intval', $donnees['module_ids']);
        unset($donnees['module_ids']);
        $this->validerModulesDuNiveau($moduleIds, (int) $donnees['niveau_id']);

        $etudiant = DB::transaction(function () use ($donnees, $moduleIds) {
            $etudiant = Etudiant::create($donnees);
            $this->enregistrerModules($etudiant, $moduleIds, (int) $donnees['annee_academique_id']);
            Audit::log('creation', $etudiant, null, $donnees + ['module_ids' => $moduleIds]);

            return $etudiant;
        });

        return redirect()->route('etudiants.index')
            ->with('success', "L'étudiant {$donnees['prenom']} {$donnees['nom']} a été ajouté.");
    }

    public function edit(Etudiant $etudiant)
    {
        return view('etudiants.create', $this->listes($etudiant) + [
            'etudiant' => $etudiant,
            'modulesInscrits' => DB::table('etudiant_module')
                ->where('etudiant_id', $etudiant->id)
                ->where('annee_academique_id', $etudiant->annee_academique_id)
                ->pluck('module_id')->all(),
        ]);
    }

    public function update(Request $request, Etudiant $etudiant)
    {
        $donnees = $request->validate($this->regles($etudiant));
        $anneeId = (int) $donnees['annee_academique_id'];
        $moduleIds = array_map('intval', $donnees['module_ids'] ?? DB::table('etudiant_module')
            ->where('etudiant_id', $etudiant->id)
            ->where('annee_academique_id', $etudiant->annee_academique_id)
            ->pluck('module_id')->all());
        unset($donnees['module_ids']);
        $modulesExistants = DB::table('etudiant_module')
            ->where('etudiant_id', $etudiant->id)
            ->where('annee_academique_id', $anneeId)
            ->pluck('module_id')->map(fn ($id) => (int) $id);

        if ($etudiant->notes()->exists()
            && ((int) $donnees['niveau_id'] !== (int) $etudiant->niveau_id
                || (int) $donnees['annee_academique_id'] !== (int) $etudiant->annee_academique_id)) {
            throw ValidationException::withMessages([
                'niveau_id' => "Le niveau et l'année académique ne peuvent pas être modifiés tant que cet étudiant possède des notes.",
            ]);
        }

        $this->validerModulesDuNiveau($moduleIds, (int) $donnees['niveau_id'], $modulesExistants->all());

        $modulesRetires = $modulesExistants->diff($moduleIds);

        if ($modulesRetires->isNotEmpty() && $etudiant->notes()
            ->where('annee_academique_id', $anneeId)
            ->whereIn('module_id', $modulesRetires)->exists()) {
            throw ValidationException::withMessages([
                'module_ids' => "Un module ayant déjà des notes ne peut pas être retiré de l'inscription.",
            ]);
        }

        DB::transaction(function () use ($etudiant, $donnees, $moduleIds, $anneeId, $modulesExistants) {
            $avant = $etudiant->only(array_keys($donnees)) + ['module_ids' => $modulesExistants->all()];
            $etudiant->update($donnees);
            $this->enregistrerModules($etudiant, $moduleIds, $anneeId);
            Audit::log('modification', $etudiant, $avant, $donnees + ['module_ids' => $moduleIds]);
        });

        return redirect()->route('etudiants.index')->with('success', "L'étudiant {$etudiant->nom_complet} a été modifié.");
    }

    public function destroy(Etudiant $etudiant)
    {
        if ($etudiant->notes()->exists()) {
            return back()->with('erreur', 'Suppression refusée : cet étudiant possède un historique de notes.');
        }

        $avant = $etudiant->toArray();
        $nomComplet = $etudiant->nom_complet;
        Audit::log('suppression', $etudiant, $avant);
        $etudiant->delete();

        return redirect()->route('etudiants.index')->with('success', "L'étudiant {$nomComplet} a été supprimé.");
    }

    private function listes(?Etudiant $etudiant = null): array
    {
        return [
            'niveaux' => Niveau::orderBy('libelle')->get(),
            'annees' => AnneeAcademique::orderByDesc('libelle')->get(),
            'modules' => Module::with('semestre', 'responsable')
                ->where(function ($query) use ($etudiant) {
                    $query->where(fn ($query) => $query->where('statut', 'actif')->where('cloture', false));
                    if ($etudiant) {
                        $query->orWhereIn('id', DB::table('etudiant_module')
                            ->where('etudiant_id', $etudiant->id)->select('module_id'));
                    }
                })
                ->orderBy('code')->get(),
        ];
    }

    private function regles(?Etudiant $etudiant = null): array
    {
        return [
            'matricule' => ['required', 'string', 'max:50', Rule::unique('etudiants')->ignore($etudiant)],
            'prenom' => 'required|string|max:100',
            'nom' => 'required|string|max:100',
            'email' => ['nullable', 'email', Rule::unique('etudiants')->ignore($etudiant)],
            'date_naissance' => 'nullable|date',
            'groupe' => 'nullable|string|max:50',
            'niveau_id' => 'required|exists:niveaux,id',
            'annee_academique_id' => 'required|exists:annees_academiques,id',
            'module_ids' => $etudiant ? 'sometimes|array|min:1' : 'required|array|min:1',
            'module_ids.*' => 'required|integer|distinct|exists:modules,id',
        ];
    }

    private function validerModulesDuNiveau(array $moduleIds, int $niveauId, array $modulesDejaInscrits = []): void
    {
        if ($moduleIds === []) {
            throw ValidationException::withMessages([
                'module_ids' => 'Sélectionnez au moins un module.',
            ]);
        }

        $nombreValide = Module::whereIn('id', $moduleIds)
            ->whereHas('responsable', fn ($query) => $query->where('role', 'enseignant')->where('actif', true))
            ->where(function ($query) use ($modulesDejaInscrits) {
                $query->where(fn ($query) => $query->where('statut', 'actif')->where('cloture', false));
                if ($modulesDejaInscrits !== []) {
                    $query->orWhereIn('id', $modulesDejaInscrits);
                }
            })
            ->whereHas('semestre', fn ($query) => $query->where('niveau_id', $niveauId))
            ->count();

        if ($nombreValide !== count($moduleIds)) {
            throw ValidationException::withMessages([
                'module_ids' => 'Chaque module doit appartenir au niveau sélectionné et avoir un enseignant actif responsable.',
            ]);
        }
    }

    private function enregistrerModules(Etudiant $etudiant, array $moduleIds, int $anneeId): void
    {
        $pivot = DB::table('etudiant_module')
            ->where('etudiant_id', $etudiant->id)
            ->where('annee_academique_id', $anneeId);

        if ($moduleIds !== []) {
            $pivot->whereNotIn('module_id', $moduleIds)->delete();
        } else {
            $pivot->delete();
        }

        $horodatage = now();
        DB::table('etudiant_module')->insertOrIgnore(array_map(
            fn (int $moduleId) => [
                'etudiant_id' => $etudiant->id,
                'module_id' => $moduleId,
                'annee_academique_id' => $anneeId,
                'created_at' => $horodatage,
                'updated_at' => $horodatage,
            ],
            $moduleIds
        ));
    }
}
