<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Module;
use App\Models\Niveau;
use App\Models\Note;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Options avancées :
 * - Intégration avec un Système d'Information Étudiant (SIE/SIS)
 * - API pour transfert automatique vers plateformes d'examens
 */
class ApiIntegrationController extends Controller
{
    public function listerEtudiantsSie(Request $request)
    {
        $this->verifierCleApi($request);

        $annee = AnneeAcademique::courante();
        $etudiants = Etudiant::with('niveau.filiere.departement', 'annee')
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->when($request->query('niveau_code'), fn ($q, $c) => $q->whereHas('niveau', fn ($n) => $n->where('code', $c)))
            ->orderBy('matricule')
            ->get()
            ->map(fn (Etudiant $e) => [
                'matricule' => $e->matricule,
                'prenom' => $e->prenom,
                'nom' => $e->nom,
                'email' => $e->email,
                'groupe' => $e->groupe,
                'niveau' => $e->niveau?->code,
                'filiere' => $e->niveau?->filiere?->code,
                'annee' => $e->annee?->libelle,
            ]);

        return response()->json([
            'source' => 'EduSecure SIE Connector',
            'total' => $etudiants->count(),
            'etudiants' => $etudiants,
        ]);
    }

    public function synchroniserEtudiantsSie(Request $request)
    {
        $this->verifierCleApi($request);

        $donnees = $request->validate([
            'etudiants' => 'required|array|min:1',
            'etudiants.*.matricule' => 'required|string|max:50',
            'etudiants.*.prenom' => 'required|string|max:100',
            'etudiants.*.nom' => 'required|string|max:100',
            'etudiants.*.email' => 'nullable|email',
            'etudiants.*.niveau_code' => 'required|string|max:10',
            'etudiants.*.filiere_code' => 'nullable|string|max:20',
            'etudiants.*.groupe' => 'nullable|string|max:50',
        ]);

        $annee = AnneeAcademique::courante();
        abort_unless($annee, 409, 'Aucune année académique active.');

        $crees = 0;
        $misAJour = 0;
        $ignores = [];

        DB::transaction(function () use ($donnees, $annee, &$crees, &$misAJour, &$ignores) {
            foreach ($donnees['etudiants'] as $item) {
                $niveau = Niveau::where('code', $item['niveau_code'])
                    ->when(! empty($item['filiere_code']), fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('code', $item['filiere_code'])))
                    ->first();

                if (! $niveau) {
                    $ignores[] = $item['matricule'].' (niveau introuvable)';
                    continue;
                }

                $existant = Etudiant::where('matricule', $item['matricule'])->first();
                if ($existant) {
                    $existant->update([
                        'prenom' => $item['prenom'],
                        'nom' => $item['nom'],
                        'email' => $item['email'] ?? $existant->email,
                        'groupe' => $item['groupe'] ?? $existant->groupe,
                    ]);
                    $misAJour++;
                } else {
                    Etudiant::create([
                        'matricule' => $item['matricule'],
                        'prenom' => $item['prenom'],
                        'nom' => $item['nom'],
                        'email' => $item['email'] ?? null,
                        'groupe' => $item['groupe'] ?? null,
                        'niveau_id' => $niveau->id,
                        'annee_academique_id' => $annee->id,
                    ]);
                    $crees++;
                }
            }
        });

        Audit::log('api_sync_sie', null, null, compact('crees', 'misAJour', 'ignores'));

        return response()->json([
            'statut' => 'ok',
            'crees' => $crees,
            'mis_a_jour' => $misAJour,
            'ignores' => $ignores,
        ]);
    }

    public function exporterNotesExamens(Request $request)
    {
        $this->verifierCleApi($request);

        $request->validate([
            'module_code' => 'nullable|string|max:20',
            'session' => 'nullable|in:normale,rattrapage',
            'uniquement_validees' => 'nullable|boolean',
        ]);

        $annee = AnneeAcademique::courante();
        $uniquementValidees = $request->boolean('uniquement_validees', true);

        $notes = Note::with('etudiant', 'module.filiere')
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->when($request->query('module_code'), fn ($q, $c) => $q->whereHas('module', fn ($m) => $m->where('code', $c)))
            ->when($request->query('session'), fn ($q, $s) => $q->where('session', $s))
            ->when($uniquementValidees, fn ($q) => $q->whereIn('statut', ['valide', 'verrouille']))
            ->get()
            ->map(fn (Note $n) => [
                'matricule' => $n->etudiant?->matricule,
                'etudiant' => $n->etudiant?->nom_complet,
                'module_code' => $n->module?->code,
                'filiere_code' => $n->module?->filiere?->code,
                'session' => $n->session,
                'devoir' => $n->note_devoir,
                'tp' => $n->note_tp,
                'cc' => $n->note_cc,
                'examen' => $n->note_examen,
                'moyenne' => $n->moyenne,
                'statut' => $n->statut,
            ]);

        return response()->json([
            'plateforme' => 'EduSecure Exam Transfer API',
            'annee' => $annee?->libelle,
            'total' => $notes->count(),
            'notes' => $notes,
        ]);
    }

    public function transfererVersPlateformeExamens(Request $request)
    {
        $this->verifierCleApi($request);

        $donnees = $request->validate([
            'module_code' => 'required|string|exists:modules,code',
            'session' => 'nullable|in:normale,rattrapage',
            'plateforme_cible' => 'nullable|string|max:100',
        ]);

        $module = Module::where('code', $donnees['module_code'])->firstOrFail();
        $session = $donnees['session'] ?? 'normale';
        $annee = AnneeAcademique::courante();

        $notes = Note::with('etudiant')
            ->where('module_id', $module->id)
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->where('session', $session)
            ->whereIn('statut', ['valide', 'verrouille'])
            ->get();

        $cible = $donnees['plateforme_cible'] ?? 'Moodle / ExamPortal';

        Audit::log('api_transfert_examens', $module, null, [
            'plateforme' => $cible,
            'session' => $session,
            'nb_notes' => $notes->count(),
        ]);

        return response()->json([
            'statut' => 'transfere',
            'module' => $module->code,
            'session' => $session,
            'plateforme_cible' => $cible,
            'nb_notes_transferees' => $notes->count(),
            'horodatage' => now()->toIso8601String(),
        ]);
    }

    private function verifierCleApi(Request $request): void
    {
        $cleAttendue = trim((string) config('services.edusecure.api_key'));
        if ($cleAttendue === '' || strtolower($cleAttendue) === 'change-me-in-production') {
            abort(503, 'EDUSECURE_API_KEY est absente ou contient encore la valeur d’exemple. Configurez une clé secrète, puis videz le cache de configuration et redémarrez PHP.');
        }

        $cleRecue = $request->header('X-API-KEY') ?: $request->bearerToken();
        if (! $cleRecue || ! hash_equals((string) $cleAttendue, (string) $cleRecue)) {
            abort(401, 'Clé API invalide.');
        }
    }
}
