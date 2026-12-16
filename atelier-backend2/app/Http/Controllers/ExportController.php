<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Niveau;
use App\Models\Note;
use App\Models\Semestre;
use App\Support\Audit;
use App\Support\ExcelExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Bulletins, PV de délibération, listes, rapports statistiques et exports Excel / CSV
class ExportController extends Controller
{
    public const CHAMPS_DISPONIBLES = [
        'matricule_nom' => 'Matricule & Nom',
        'moyenne' => 'Moyenne Générale',
        'credits' => 'Crédits ECTS',
        'decision' => 'Décision du Jury',
        'detail_ue' => 'Détail par Module',
        'classement' => 'Classement',
    ];

    public function index(Request $request)
    {
        $role = auth()->user()->role;
        $estChef = $role === 'chef_filiere';
        $userId = auth()->id();

        $niveaux = Niveau::with('semestres', 'filiere')
            ->when($estChef, fn ($q) => $q->whereHas('filiere', fn ($f) => $f->where('responsable_id', $userId)))
            ->orderBy('libelle')->get();
        $semestres = Semestre::with('niveau.filiere.departement', 'modules')
            ->when($estChef, fn ($q) => $q->whereHas('niveau.filiere', fn ($f) => $f->where('responsable_id', $userId)))
            ->orderBy('code')->get();
        $etudiants = Etudiant::query()
            ->when($estChef, fn ($q) => $q->whereHas('niveau.filiere', fn ($f) => $f->where('responsable_id', $userId)))
            ->orderBy('nom')->orderBy('prenom')->get();

        // Aperçu initial du premier semestre disponible (ou celui sélectionné)
        $semestreApercu = $request->filled('semestre_id')
            ? $semestres->firstWhere('id', (int) $request->semestre_id)
            : $semestres->first();

        $apercu = null;
        if ($semestreApercu) {
            $annee = $request->filled('annee_academique_id')
            ? AnneeAcademique::find($request->integer('annee_academique_id'))
            : AnneeAcademique::courante();
            $etudiantApercu = $this->etudiantsInscritsDansSemestre($semestreApercu, $annee)
                ->orderBy('nom')->orderBy('prenom')->first();
            if ($etudiantApercu) {
                $apercu = [
                    'semestre' => $semestreApercu,
                    'annee' => $annee,
                    'bulletin' => $this->bulletin($etudiantApercu, $semestreApercu, $annee),
                ];
            }
        }

        return view('exports.index', [
            'niveaux' => $niveaux,
            'semestres' => $semestres,
            'etudiants' => $etudiants,
            'annees' => AnneeAcademique::orderByDesc('libelle')->get(),
            'champsDisponibles' => self::CHAMPS_DISPONIBLES,
            'apercu' => $apercu,
            'historique' => DB::table('exports')
                ->leftJoin('users', 'users.id', '=', 'exports.user_id')
                ->when($estChef, fn ($q) => $q->where('exports.user_id', $userId))
                ->select('exports.*', 'users.prenom', 'users.nom')->orderByDesc('exports.id')->limit(10)->get(),
        ]);
    }

    public function generer(Request $request)
    {
        $donnees = $request->validate([
            'type' => 'required|in:bulletin,releve_notes,pv_deliberation,liste_etudiants,donnees_brutes,rapport_statistique',
            'format' => 'required|in:pdf,xlsx,csv',
            'semestre_id' => 'required|exists:semestres,id',
            'etudiant_id' => 'nullable|exists:etudiants,id',
            'annee_academique_id' => 'nullable|exists:annees_academiques,id',
            'session' => 'nullable|in:normale,rattrapage',
            'champs' => 'nullable|array',
            'champs.*' => 'in:'.implode(',', array_keys(self::CHAMPS_DISPONIBLES)),
        ]);

        $type = $donnees['type'];
        $format = $donnees['format'];

        if (in_array($type, ['bulletin', 'releve_notes'], true) && $format === 'pdf') {
            return $this->bulletins($request);
        }
        if ($type === 'pv_deliberation' && $format === 'pdf') {
            return $this->pv($request);
        }
        if ($type === 'liste_etudiants' && $format === 'pdf') {
            return $this->listeEtudiants($request);
        }
        if ($type === 'rapport_statistique' && $format === 'pdf') {
            return $this->rapportStatistique($request);
        }
        if ($format === 'xlsx') {
            return $this->xlsx($request);
        }

        return $this->csv($request);
    }

    // Bulletin d'un étudiant ou de toute une classe (un bulletin par page)
    public function bulletins(Request $request)
    {
        $request->validate([
            'semestre_id' => 'required|exists:semestres,id',
            'etudiant_id' => 'nullable|exists:etudiants,id',
            'session' => 'nullable|in:normale,rattrapage',
            'champs' => 'nullable|array',
        ]);
        $semestre = Semestre::with('niveau.filiere.departement', 'modules')->findOrFail($request->semestre_id);
        $this->autoriserSemestre($semestre);

        $annee = $request->filled('annee_academique_id')
            ? AnneeAcademique::find($request->integer('annee_academique_id'))
            : AnneeAcademique::courante();
        $session = $request->input('session', 'normale');
        $champs = $this->champsActifs($request);

        if ($request->filled('etudiant_id')) {
            $etudiant = $this->etudiantsInscritsDansSemestre($semestre, $annee)
                ->whereKey($request->integer('etudiant_id'))->first();
            if (! $etudiant) {
                return back()->with('erreur', "Cet étudiant n'est inscrit à aucun module de ce semestre pour cette année.");
            }
            $etudiants = collect([$etudiant]);
        } else {
            $etudiants = $this->etudiantsInscritsDansSemestre($semestre, $annee)
                ->orderBy('nom')->orderBy('prenom')->get();
        }

        if ($etudiants->isEmpty()) {
            return back()->with('erreur', 'Aucun étudiant dans ce niveau.');
        }

        $classement = $this->classement($semestre, $annee, $session);
        $bulletins = $etudiants->map(fn ($e) => $this->bulletin($e, $semestre, $annee, $session) + ['rang' => $classement[$e->id] ?? null, 'effectif' => count($classement)]);

        $this->historique($request->input('type') === 'releve_notes' ? 'releve_notes' : 'bulletin', 'pdf', $semestre, $session, $champs);

        return view('exports.bulletin', [
            'bulletins' => $bulletins,
            'semestre' => $semestre,
            'annee' => $annee,
            'session' => $session,
            'champs' => $champs,
        ]);
    }

    // Procès-verbal de délibération d'un semestre
    public function pv(Request $request)
    {
        $request->validate([
            'semestre_id' => 'required|exists:semestres,id',
            'session' => 'nullable|in:normale,rattrapage',
            'champs' => 'nullable|array',
        ]);
        $semestre = Semestre::with('niveau.filiere.departement', 'modules')->findOrFail($request->semestre_id);
        $this->autoriserSemestre($semestre);

        $annee = $request->filled('annee_academique_id')
            ? AnneeAcademique::find($request->integer('annee_academique_id'))
            : AnneeAcademique::courante();
        $session = $request->input('session', 'normale');
        $champs = $this->champsActifs($request);
        $etudiants = $this->etudiantsInscritsDansSemestre($semestre, $annee)
            ->orderBy('nom')->orderBy('prenom')->get();

        if ($etudiants->isEmpty()) {
            return back()->with('erreur', 'Aucun étudiant dans ce niveau.');
        }

        $classement = $this->classement($semestre, $annee, $session);

        $lignes = $etudiants->map(fn ($e) => $this->bulletin($e, $semestre, $annee, $session) + ['rang' => $classement[$e->id] ?? null])
            ->sortBy(fn ($l) => $l['rang'] ?? 999)->values();

        $admis = $lignes->where('decision', 'Admis(e)')->count();
        $this->historique('pv_deliberation', 'pdf', $semestre, $session, $champs);

        return view('exports.pv', [
            'lignes' => $lignes,
            'semestre' => $semestre,
            'annee' => $annee,
            'session' => $session,
            'champs' => $champs,
            'stats' => [
                'effectif' => $lignes->count(),
                'admis' => $admis,
                'taux' => $lignes->count() ? round($admis / $lignes->count() * 100, 1) : 0,
                'moyenne' => $lignes->whereNotNull('moyenne')->avg('moyenne'),
            ],
        ]);
    }

    public function listeEtudiants(Request $request)
    {
        $request->validate(['semestre_id' => 'required|exists:semestres,id']);
        $semestre = Semestre::with('niveau.filiere.departement')->findOrFail($request->semestre_id);
        $this->autoriserSemestre($semestre);

        $annee = $request->filled('annee_academique_id')
            ? AnneeAcademique::find($request->integer('annee_academique_id'))
            : AnneeAcademique::courante();
        $etudiants = $this->etudiantsInscritsDansSemestre($semestre, $annee)
            ->orderBy('nom')->orderBy('prenom')->get();

        if ($etudiants->isEmpty()) {
            return back()->with('erreur', 'Aucun étudiant dans ce niveau.');
        }

        $this->historique('liste_etudiants', 'pdf', $semestre, $request->input('session', 'normale'));

        return view('exports.liste_etudiants', compact('etudiants', 'semestre', 'annee'));
    }

    public function rapportStatistique(Request $request)
    {
        $request->validate([
            'semestre_id' => 'required|exists:semestres,id',
            'session' => 'nullable|in:normale,rattrapage',
        ]);
        $semestre = Semestre::with('niveau.filiere.departement', 'modules')->findOrFail($request->semestre_id);
        $this->autoriserSemestre($semestre);

        $annee = $request->filled('annee_academique_id')
            ? AnneeAcademique::find($request->integer('annee_academique_id'))
            : AnneeAcademique::courante();
        $session = $request->input('session', 'normale');
        $etudiants = $this->etudiantsInscritsDansSemestre($semestre, $annee)
            ->orderBy('nom')->orderBy('prenom')->get();

        if ($etudiants->isEmpty()) {
            return back()->with('erreur', 'Aucun étudiant dans ce niveau.');
        }

        $bulletins = $etudiants->map(fn ($e) => $this->bulletin($e, $semestre, $annee, $session));
        $admis = $bulletins->where('decision', 'Admis(e)')->count();
        $ajournes = $bulletins->where('decision', 'Ajourné(e)')->count();
        $attente = $bulletins->where('decision', 'En attente')->count();

        $tranches = [
            '0 – 8' => $bulletins->filter(fn ($b) => $b['moyenne'] !== null && $b['moyenne'] < 8)->count(),
            '8 – 10' => $bulletins->filter(fn ($b) => $b['moyenne'] !== null && $b['moyenne'] >= 8 && $b['moyenne'] < 10)->count(),
            '10 – 12' => $bulletins->filter(fn ($b) => $b['moyenne'] !== null && $b['moyenne'] >= 10 && $b['moyenne'] < 12)->count(),
            '12 – 14' => $bulletins->filter(fn ($b) => $b['moyenne'] !== null && $b['moyenne'] >= 12 && $b['moyenne'] < 14)->count(),
            '14 – 16' => $bulletins->filter(fn ($b) => $b['moyenne'] !== null && $b['moyenne'] >= 14 && $b['moyenne'] < 16)->count(),
            '16 – 20' => $bulletins->filter(fn ($b) => $b['moyenne'] !== null && $b['moyenne'] >= 16)->count(),
        ];

        $statsModules = $semestre->modules->map(function ($module) use ($bulletins) {
            $moyennes = $bulletins->map(fn ($b) => collect($b['lignes'])->firstWhere('module.id', $module->id)['moyenne'] ?? null)
                ->filter(fn ($m) => $m !== null);

            return [
                'module' => $module,
                'effectif' => $moyennes->count(),
                'moyenne' => $moyennes->isNotEmpty() ? round($moyennes->avg(), 2) : null,
                'min' => $moyennes->isNotEmpty() ? $moyennes->min() : null,
                'max' => $moyennes->isNotEmpty() ? $moyennes->max() : null,
                'taux_reussite' => $moyennes->isNotEmpty() ? round($moyennes->filter(fn ($m) => $m >= 10)->count() / $moyennes->count() * 100, 1) : 0,
            ];
        });

        $this->historique('rapport_statistique', 'pdf', $semestre, $session);

        return view('exports.rapport', [
            'semestre' => $semestre,
            'annee' => $annee,
            'session' => $session,
            'effectif' => $bulletins->count(),
            'admis' => $admis,
            'ajournes' => $ajournes,
            'attente' => $attente,
            'moyennePromo' => $bulletins->whereNotNull('moyenne')->avg('moyenne'),
            'tranches' => $tranches,
            'statsModules' => $statsModules,
        ]);
    }

    // Export des notes d'un semestre au format CSV (ouvrable avec Excel)
    public function csv(Request $request)
    {
        $request->validate([
            'semestre_id' => 'required|exists:semestres,id',
            'session' => 'nullable|in:normale,rattrapage',
            'champs' => 'nullable|array',
        ]);
        $semestre = Semestre::with('modules', 'niveau.filiere')->findOrFail($request->semestre_id);
        $this->autoriserSemestre($semestre);

        $annee = $request->filled('annee_academique_id')
            ? AnneeAcademique::find($request->integer('annee_academique_id'))
            : AnneeAcademique::courante();
        $session = $request->input('session', 'normale');
        $champs = $this->champsActifs($request);
        $typeExport = in_array($request->input('type'), ['liste_etudiants', 'donnees_brutes', 'bulletin', 'releve_notes', 'pv_deliberation', 'rapport_statistique'], true)
            ? $request->input('type')
            : 'donnees_brutes';

        $etudiants = Etudiant::where('niveau_id', $semestre->niveau_id)
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->orderBy('nom')->get();

        if ($etudiants->isEmpty()) {
            return back()->with('erreur', 'Aucun étudiant dans ce niveau.');
        }

        $this->historique($typeExport, 'csv', $semestre, $session, $champs);

        $lignes = $this->construireLignesTable($semestre, $etudiants, $annee, $session, $typeExport, $champs);
        $nomFichier = ($typeExport === 'liste_etudiants' ? 'etudiants_' : 'notes_').str_replace(' ', '_', $semestre->niveau->code.'_'.$semestre->code).'.csv';

        return response()->streamDownload(function () use ($lignes) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF"); // accents corrects dans Excel
            foreach ($lignes as $ligne) {
                $formatee = array_map(fn ($v) => is_float($v) ? number_format($v, 2, ',', '') : $v, $ligne);
                fputcsv($f, $formatee, ';');
            }
            fclose($f);
        }, $nomFichier, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(Request $request)
    {
        $request->validate([
            'semestre_id' => 'required|exists:semestres,id',
            'session' => 'nullable|in:normale,rattrapage',
            'champs' => 'nullable|array',
        ]);
        $semestre = Semestre::with('modules', 'niveau.filiere')->findOrFail($request->semestre_id);
        $this->autoriserSemestre($semestre);

        $annee = $request->filled('annee_academique_id')
            ? AnneeAcademique::find($request->integer('annee_academique_id'))
            : AnneeAcademique::courante();
        $session = $request->input('session', 'normale');
        $champs = $this->champsActifs($request);
        $typeExport = in_array($request->input('type'), ['liste_etudiants', 'donnees_brutes', 'bulletin', 'releve_notes', 'pv_deliberation', 'rapport_statistique'], true)
            ? $request->input('type')
            : 'donnees_brutes';

        $etudiants = Etudiant::where('niveau_id', $semestre->niveau_id)
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->orderBy('nom')->get();

        if ($etudiants->isEmpty()) {
            return back()->with('erreur', 'Aucun étudiant dans ce niveau.');
        }

        $this->historique($typeExport, 'xlsx', $semestre, $session, $champs);

        $lignes = $this->construireLignesTable($semestre, $etudiants, $annee, $session, $typeExport, $champs);
        $contenu = ExcelExporter::genererXlsx($lignes, $semestre->niveau->code.' '.$semestre->code);
        $nomFichier = ($typeExport === 'liste_etudiants' ? 'etudiants_' : 'notes_').str_replace(' ', '_', $semestre->niveau->code.'_'.$semestre->code).'.xlsx';

        return response($contenu, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$nomFichier.'"',
        ]);
    }

    private function construireLignesTable(Semestre $semestre, $etudiants, ?AnneeAcademique $annee, string $session, string $type, array $champs): array
    {
        if ($type === 'liste_etudiants') {
            $lignes = [['Matricule', 'Nom', 'Prénom', 'Email', 'Groupe', 'Date de naissance']];
            foreach ($etudiants as $e) {
                $lignes[] = [$e->matricule, $e->nom, $e->prenom, $e->email ?? '', $e->groupe ?? '', $e->date_naissance?->format('d/m/Y') ?? ''];
            }

            return $lignes;
        }

        $classement = $this->classement($semestre, $annee, $session);
        $inclureModules = in_array('detail_ue', $champs, true);
        $inclureClassement = in_array('classement', $champs, true);
        $inclureMoyenne = in_array('moyenne', $champs, true);
        $inclureCredits = in_array('credits', $champs, true);
        $inclureDecision = in_array('decision', $champs, true);

        $entete = ['Matricule', 'Nom', 'Prénom'];
        if ($inclureClassement) {
            $entete[] = 'Rang';
        }
        if ($inclureModules) {
            foreach ($semestre->modules as $m) {
                $entete[] = $m->code.' (coef '.$m->coefficient.')';
            }
        }
        if ($inclureMoyenne) {
            $entete[] = 'Moyenne';
        }
        if ($inclureCredits) {
            $entete[] = 'Crédits';
        }
        if ($inclureDecision) {
            $entete[] = 'Décision';
        }

        $lignes = [$entete];
        foreach ($etudiants as $e) {
            $b = $this->bulletin($e, $semestre, $annee, $session);
            $ligne = [$e->matricule, $e->nom, $e->prenom];
            if ($inclureClassement) {
                $ligne[] = $classement[$e->id] ?? '';
            }
            if ($inclureModules) {
                foreach ($b['lignes'] as $l) {
                    $ligne[] = $l['moyenne'] !== null ? $l['moyenne'] : '';
                }
            }
            if ($inclureMoyenne) {
                $ligne[] = $b['moyenne'] !== null ? $b['moyenne'] : '';
            }
            if ($inclureCredits) {
                $ligne[] = $b['credits'].'/'.$b['credits_total'];
            }
            if ($inclureDecision) {
                $ligne[] = $b['decision'];
            }
            $lignes[] = $ligne;
        }

        return $lignes;
    }

    // Calcule les résultats d'un étudiant pour un semestre (notes validées uniquement)
    private function bulletin(Etudiant $etudiant, Semestre $semestre, ?AnneeAcademique $annee = null, string $session = 'normale'): array
    {
        $modulesInscrits = DB::table('etudiant_module')
            ->where('etudiant_id', $etudiant->id)
            ->where('annee_academique_id', $annee?->id ?? $etudiant->annee_academique_id)
            ->pluck('module_id');
        $modules = $semestre->modules->whereIn('id', $modulesInscrits)->values();

        $notes = Note::where('etudiant_id', $etudiant->id)
            ->whereIn('module_id', $modules->pluck('id'))
            ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id))
            ->when($session === 'normale', fn ($q) => $q->where('session', 'normale'))
            ->whereIn('statut', ['valide', 'verrouille'])
            ->get()->groupBy('module_id');

        $lignes = [];
        $somme = $coefs = $credits = $creditsTotal = 0;
        $complet = $modules->isNotEmpty();

        foreach ($modules as $module) {
            // En session de rattrapage, on garde la meilleure note entre normale et rattrapage
            $note = $notes->get($module->id, collect())->sortByDesc('moyenne')->first();
            $moyenne = $note?->moyenne !== null ? (float) $note->moyenne : null;
            $creditsTotal += $module->credits;

            if ($moyenne === null) {
                $complet = false;
            } else {
                $somme += $moyenne * $module->coefficient;
                $coefs += $module->coefficient;
                if ($moyenne >= 10) {
                    $credits += $module->credits;
                }
            }
            $lignes[] = ['module' => $module, 'note' => $note, 'moyenne' => $moyenne];
        }

        $moyenneGenerale = $coefs ? round($somme / $coefs, 2) : null;
        $decision = $this->decisionJury($complet, $moyenneGenerale);

        return [
            'etudiant' => $etudiant,
            'lignes' => $lignes,
            'moyenne' => $moyenneGenerale,
            'credits' => $credits,
            'credits_total' => $creditsTotal,
            'decision' => $decision,
            'mention' => $this->mention($complet ? $moyenneGenerale : null),
        ];
    }

    // Rang de chaque étudiant du niveau (moyenne décroissante)
    private function classement(Semestre $semestre, ?AnneeAcademique $annee = null, string $session = 'normale'): array
    {
        $moyennes = $this->etudiantsInscritsDansSemestre($semestre, $annee)
            ->get()
            ->mapWithKeys(fn ($e) => [$e->id => $this->bulletin($e, $semestre, $annee, $session)['moyenne']])
            ->filter(fn ($m) => $m !== null)->sortDesc();

        $rangs = [];
        $rang = 0;
        $precedente = null;
        foreach ($moyennes as $id => $moyenne) {
            $rang++;
            $rangs[$id] = ($moyenne === $precedente) ? end($rangs) : $rang;
            $precedente = $moyenne;
        }

        return $rangs;
    }

    private function etudiantsInscritsDansSemestre(Semestre $semestre, ?AnneeAcademique $annee)
    {
        return Etudiant::query()
            ->where('etudiants.niveau_id', $semestre->niveau_id)
            ->when($annee, fn ($query) => $query->where('etudiants.annee_academique_id', $annee->id))
            ->whereExists(function ($query) use ($semestre, $annee) {
                $query->selectRaw('1')
                    ->from('etudiant_module')
                    ->join('modules', 'modules.id', '=', 'etudiant_module.module_id')
                    ->whereColumn('etudiant_module.etudiant_id', 'etudiants.id')
                    ->whereColumn('etudiant_module.annee_academique_id', 'etudiants.annee_academique_id')
                    ->where('modules.semestre_id', $semestre->id)
                    ->when($annee, fn ($query) => $query->where('etudiant_module.annee_academique_id', $annee->id));
            });
    }

    private function champsActifs(Request $request): array
    {
        $champs = $request->input('champs');
        if (! is_array($champs) || empty($champs)) {
            return ['matricule_nom', 'moyenne', 'credits', 'decision', 'detail_ue', 'classement'];
        }

        return array_values(array_intersect($champs, array_keys(self::CHAMPS_DISPONIBLES)));
    }

    private function autoriserSemestre(Semestre $semestre): void
    {
        if (auth()->user()->role === 'chef_filiere') {
            abort_unless((int) $semestre->niveau?->filiere?->responsable_id === (int) auth()->id(), 403);
        }
    }

    private function mention(?float $moyenne): string
    {
        return match (true) {
            $moyenne === null => 'En attente',
            $moyenne >= 18 => 'Excellent',
            $moyenne >= 16 => 'Très bien',
            $moyenne >= 14 => 'Bien',
            $moyenne >= 12 => 'Assez bien',
            $moyenne >= 10 => 'Passable',
            default => 'Insuffisant',
        };
    }

    private function decisionJury(bool $complet, ?float $moyenne): string
    {
        if (! $complet || $moyenne === null) {
            return 'En attente';
        }

        return $moyenne >= 10 ? 'Admis(e)' : 'Ajourné(e)';
    }

    private function historique(string $type, string $format, Semestre $semestre, string $session = 'normale', ?array $champs = null): void
    {
        $anneeId = request()->filled('annee_academique_id')
            ? (int) request()->input('annee_academique_id')
            : AnneeAcademique::courante()?->id;

        DB::table('exports')->insert([
            'user_id' => auth()->id(),
            'type' => $type,
            'format' => $format,
            'niveau_id' => $semestre->niveau_id,
            'semestre_id' => $semestre->id,
            'annee_academique_id' => $anneeId,
            'session' => $session,
            'champs' => $champs ? json_encode($champs, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Audit::log('export_'.$type, null, null, ['semestre' => $semestre->code, 'format' => $format, 'session' => $session]);
    }
}
