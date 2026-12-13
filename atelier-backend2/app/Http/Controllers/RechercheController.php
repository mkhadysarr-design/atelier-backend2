<?php

namespace App\Http\Controllers;

use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Module;
use Illuminate\Http\Request;

class RechercheController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $terme = trim((string) $request->query('q', ''));
        $echappe = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $terme);
        $user = auth()->user();
        $role = $user->role;

        $etudiants = collect();
        $modules = collect();
        $feuilles = collect();

        if ($terme !== '') {
            if (in_array($role, ['administrateur', 'scolarite'], true)) {
                $etudiants = Etudiant::with('niveau')
                    ->where(fn ($q) => $q->where('matricule', 'like', "%$echappe%")
                        ->orWhere('nom', 'like', "%$echappe%")
                        ->orWhere('prenom', 'like', "%$echappe%"))
                    ->orderBy('nom')->limit(15)->get();
            }

            $modules = Module::with('filiere', 'semestre.niveau')
                ->when($role === 'enseignant', fn ($q) => $q->where('responsable_id', $user->id))
                ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('responsable_id', $user->id)))
                ->where(fn ($q) => $q->where('code', 'like', "%$echappe%")->orWhere('intitule', 'like', "%$echappe%"))
                ->orderBy('code')->limit(15)->get();

            $feuilles = FeuilleNote::with('module')
                ->when($role === 'enseignant', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('responsable_id', $user->id)))
                ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('responsable_id', $user->id)))
                ->where('nom_fichier', 'like', "%$echappe%")
                ->latest()->limit(15)->get();
        }

        return view('recherche.index', compact('terme', 'etudiants', 'modules', 'feuilles'));
    }
}
