<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Niveau;
use App\Support\Audit;
use Illuminate\Http\Request;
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
        return view('etudiants.create', $this->listes() + ['etudiant' => new Etudiant]);
    }

    public function show(Etudiant $etudiant)
    {
        $etudiant->load(['niveau.filiere', 'annee', 'notes.module.semestre', 'notes']);

        return view('etudiants.show', compact('etudiant'));
    }

    public function store(Request $request)
    {
        $donnees = $request->validate($this->regles());
        $etudiant = Etudiant::create($donnees);
        Audit::log('creation', $etudiant, null, $donnees);

        return redirect()->route('etudiants.index')
            ->with('success', "L'étudiant {$donnees['prenom']} {$donnees['nom']} a été ajouté.");
    }

    public function edit(Etudiant $etudiant)
    {
        return view('etudiants.create', $this->listes() + ['etudiant' => $etudiant]);
    }

    public function update(Request $request, Etudiant $etudiant)
    {
        $donnees = $request->validate($this->regles($etudiant));
        if ($etudiant->notes()->exists()
            && ((int) $donnees['niveau_id'] !== (int) $etudiant->niveau_id
                || (int) $donnees['annee_academique_id'] !== (int) $etudiant->annee_academique_id)) {
            throw ValidationException::withMessages([
                'niveau_id' => "Le niveau et l'année académique ne peuvent pas être modifiés tant que cet étudiant possède des notes.",
            ]);
        }

        $avant = $etudiant->only(array_keys($donnees));
        $etudiant->update($donnees);
        Audit::log('modification', $etudiant, $avant, $donnees);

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

    private function listes(): array
    {
        return [
            'niveaux' => Niveau::orderBy('libelle')->get(),
            'annees' => AnneeAcademique::orderByDesc('libelle')->get(),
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
        ];
    }
}
