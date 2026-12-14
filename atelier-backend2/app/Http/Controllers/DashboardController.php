<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Module;
use App\Models\Note;
use App\Support\Alertes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = auth()->user();
        $role = $user->role;
        $annee = AnneeAcademique::courante();
        $periode = $request->get('periode', 'annee');

        $scopeModules = fn ($query) => $query
            ->when($role === 'enseignant', fn ($q) => $q->where('responsable_id', $user->id))
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('responsable_id', $user->id)));

        $scopeParModule = fn ($query) => $query
            ->when($annee && $periode !== 'historique', fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->when($role === 'enseignant', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('responsable_id', $user->id)))
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('responsable_id', $user->id)));

        $etudiantsQuery = Etudiant::query()
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->when($role === 'enseignant', function ($q) use ($user) {
                $niveauIds = Module::where('responsable_id', $user->id)
                    ->join('semestres', 'semestres.id', '=', 'modules.semestre_id')
                    ->select('semestres.niveau_id');
                $q->whereIn('niveau_id', $niveauIds);
            })
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('niveau.filiere', fn ($f) => $f->where('responsable_id', $user->id)));

        $stats = [
            'etudiants' => $etudiantsQuery->count(),
            'modules' => $scopeModules(Module::where('statut', 'actif'))->count(),
            'modules_clotures' => $scopeModules(Module::where('statut', 'actif')->where('cloture', true))->count(),
            'modules_non_clotures' => $scopeModules(Module::where('statut', 'actif')->where('cloture', false))->count(),
            'feuilles' => $scopeParModule(FeuilleNote::query())->count(),
            'en_attente' => $scopeParModule(Note::where('statut', 'soumis'))->count(),
            'validees' => $scopeParModule(Note::whereIn('statut', ['valide', 'verrouille']))->count(),
            'erreurs_signalees' => $scopeParModule(FeuilleNote::where('statut_ocr', 'erreur'))->count()
                + $scopeParModule(Note::where('statut', 'rejete'))->count(),
        ];

        $suiviValidations = [
            'brouillon' => $scopeParModule(Note::where('statut', 'brouillon'))->count(),
            'soumis' => $stats['en_attente'],
            'valide' => $scopeParModule(Note::where('statut', 'valide'))->count(),
            'rejete' => $scopeParModule(Note::where('statut', 'rejete'))->count(),
            'verrouille' => $scopeParModule(Note::where('statut', 'verrouille'))->count(),
        ];

        $octetsUtilises = (int) $scopeParModule(FeuilleNote::query())->sum('taille');
        $quotaOctets = 10 * 1024 * 1024 * 1024; // 10 Go
        $stockage = [
            'octets' => $octetsUtilises,
            'libelle' => $octetsUtilises >= 1048576
                ? number_format($octetsUtilises / 1048576, 2, ',', ' ').' Mo'
                : number_format($octetsUtilises / 1024, 1, ',', ' ').' Ko',
            'pourcentage' => min(100, max($octetsUtilises > 0 ? 2 : 0, round($octetsUtilises / $quotaOctets * 100, 1))),
        ];

        // Répartition des moyennes validées par tranche
        $tranches = ['0-8' => [0, 8], '8-10' => [8, 10], '10-12' => [10, 12], '12-14' => [12, 14], '14-16' => [14, 16], '16-20' => [16, 20.01]];
        $repartition = [];
        foreach ($tranches as $libelle => [$min, $max]) {
            $repartition[$libelle] = $scopeParModule(Note::whereNotNull('moyenne'))
                ->whereIn('statut', ['valide', 'verrouille'])
                ->where('moyenne', '>=', $min)
                ->where('moyenne', '<', $max)
                ->count();
        }

        $alertes = Alertes::pourUtilisateur($user);

        $activites = DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->select('journal_audit.*', 'users.prenom', 'users.nom')
            ->when(in_array($role, ['enseignant', 'chef_filiere'], true), fn ($q) => $q->where('journal_audit.user_id', $user->id))
            ->orderByDesc('journal_audit.id')->limit(8)->get();

        return view('dashboard', compact('stats', 'suiviValidations', 'stockage', 'periode', 'repartition', 'alertes', 'activites'));
    }
}
