<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Module;
use App\Support\AnalyseNotesIA;
use Illuminate\Http\Request;

class AnalyseIaController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = auth()->user();
        $role = $user->role;

        $modules = Module::with('semestre.niveau', 'filiere')
            ->where('statut', 'actif')
            ->when($role === 'enseignant', fn ($q) => $q->where('responsable_id', $user->id))
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('responsable_id', $user->id)))
            ->orderBy('code')
            ->get();

        $moduleId = $request->integer('module_id');
        $module = $moduleId
            ? $modules->first(fn (Module $m) => (int) $m->id === $moduleId)
            : $modules->first();

        if ($moduleId && ! $module) {
            abort(403);
        }

        $annee = AnneeAcademique::courante();
        $analyse = $module ? AnalyseNotesIA::analyserModule($module, $annee) : null;

        return view('analyses.index', [
            'modules' => $modules,
            'module' => $module,
            'annee' => $annee,
            'analyse' => $analyse,
        ]);
    }
}
