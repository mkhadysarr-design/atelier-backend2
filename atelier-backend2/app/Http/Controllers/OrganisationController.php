<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\Document;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Niveau;
use App\Models\Semestre;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Département → Filière → Niveau → Semestre → Module
class OrganisationController extends Controller
{
    public function index(Request $request)
    {
        $recherche = $request->recherche
            ? str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $request->recherche)
            : null;
        $tri = in_array($request->tri, ['code', 'intitule', 'statut'], true) ? $request->tri : 'code';

        return view('organisation.index', [
            'modules' => Module::with('filiere', 'semestre.niveau', 'responsable')
                ->withCount('notes', 'feuillesNotes')
                ->when($recherche, fn ($q, $r) => $q->where(fn ($q) => $q->where('code', 'like', "%$r%")
                    ->orWhere('intitule', 'like', "%$r%")
                    ->orWhereHas('responsable', fn ($u) => $u->where('nom', 'like', "%$r%")->orWhere('prenom', 'like', "%$r%"))))
                ->when($request->filiere_id, fn ($q, $f) => $q->where('filiere_id', $f))
                ->when($request->statut, fn ($q, $s) => $q->where('statut', $s))
                ->orderBy($tri)->paginate(10)->withQueryString(),
            'departements' => Departement::with('chef')->withCount('filieres')->orderBy('nom')->get(),
            'filieres' => Filiere::with('departement', 'responsable')->orderBy('nom')->get(),
            'niveaux' => Niveau::with('filiere')->withCount('etudiants')->orderBy('libelle')->get(),
            'semestres' => Semestre::with('niveau')->orderBy('code')->get(),
            'enseignants' => User::where('role', 'enseignant')->where('actif', true)->orderBy('nom')->get(),
            'chefsFiliere' => User::where('role', 'chef_filiere')->where('actif', true)->orderBy('nom')->get(),
            'utilisateurs' => User::where('actif', true)->orderBy('nom')->get(),
            'documents' => Document::with('documentable', 'auteur')->latest()->get(),
            'annees' => AnneeAcademique::orderByDesc('libelle')->get(),
            'historiqueOrganisation' => DB::table('journal_audit')
                ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
                ->whereIn('cible_type', ['Departement', 'Filiere', 'Niveau', 'Semestre', 'Module', 'Document', 'AnneeAcademique'])
                ->select('journal_audit.*', 'users.prenom', 'users.nom')
                ->orderByDesc('journal_audit.id')
                ->limit(15)
                ->get(),
            'allModules' => Module::orderBy('code')->get(),
            'module' => new Module(['coefficient' => 1, 'credits' => 3, 'statut' => 'actif']),
        ]);
    }

    public function editElement(string $type, int $id)
    {
        $classe = $this->classeElement($type);
        $element = $classe::findOrFail($id);
        $this->autoriserActionElement($type, $element);

        $historique = DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->where('cible_type', class_basename($element))
            ->where('cible_id', $element->getKey())
            ->select('journal_audit.*', 'users.prenom', 'users.nom')
            ->orderByDesc('journal_audit.id')
            ->limit(15)
            ->get();

        return view('organisation.element', [
            'type' => $type,
            'element' => $element,
            'historique' => $historique,
            'departements' => Departement::orderBy('nom')->get(),
            'filieres' => Filiere::orderBy('nom')->get(),
            'niveaux' => Niveau::orderBy('libelle')->get(),
            'enseignants' => User::where('role', 'enseignant')->where('actif', true)->orderBy('nom')->get(),
            'chefsFiliere' => User::where('role', 'chef_filiere')->where('actif', true)->orderBy('nom')->get(),
            'utilisateurs' => User::where('actif', true)->orderBy('nom')->get(),
        ]);
    }

    public function updateElement(Request $request, string $type, int $id)
    {
        $classe = $this->classeElement($type);
        $element = $classe::findOrFail($id);
        $this->autoriserActionElement($type, $element);

        $donnees = $this->validerElement($request, $type, $element);
        if (auth()->user()->role === 'chef_filiere') {
            $filiereCible = match ($type) {
                'niveau' => Filiere::find($donnees['filiere_id']),
                'semestre' => Niveau::with('filiere')->find($donnees['niveau_id'])?->filiere,
                default => $element,
            };
            abort_unless($filiereCible && (int) $filiereCible->responsable_id === (int) auth()->id(), 403);
        }

        $parentModifieAvecDependances = match ($type) {
            'filiere' => (int) $donnees['departement_id'] !== (int) $element->departement_id
                && ($element->niveaux()->exists() || $element->modules()->exists()),
            'niveau' => (int) $donnees['filiere_id'] !== (int) $element->filiere_id
                && ($element->semestres()->exists() || $element->etudiants()->exists()),
            'semestre' => (int) $donnees['niveau_id'] !== (int) $element->niveau_id
                && $element->modules()->exists(),
            default => false,
        };

        if ($parentModifieAvecDependances) {
            throw ValidationException::withMessages([
                'parent' => 'Le rattachement ne peut pas être modifié tant que cet élément possède des données rattachées.',
            ]);
        }

        $avant = $element->toArray();
        $element->update($donnees);
        Audit::log('modification', $element, $avant, $element->toArray());

        return redirect()->route('organisation.index')
            ->with('success', ucfirst($type).' mis à jour.');
    }

    public function editModule(Module $module)
    {
        $this->autoriserFiliere($module->filiere_id);

        $historique = DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->where('cible_type', 'Module')
            ->where('cible_id', $module->id)
            ->select('journal_audit.*', 'users.prenom', 'users.nom')
            ->orderByDesc('journal_audit.id')
            ->limit(15)
            ->get();

        return view('organisation.module', [
            'module' => $module,
            'historique' => $historique,
            'filieres' => Filiere::orderBy('nom')->get(),
            'semestres' => Semestre::with('niveau')->orderBy('code')->get(),
            'enseignants' => User::where('role', 'enseignant')->where('actif', true)->orderBy('nom')->get(),
        ]);
    }

    public function storeModule(Request $request)
    {
        $donnees = $this->validerModule($request);
        $this->autoriserFiliere((int) $donnees['filiere_id']);

        $module = Module::create($donnees);
        Audit::log('creation', $module, null, $module->toArray());

        return back()->with('success', "Le module {$module->code} a été créé.");
    }

    public function importerCsv(Request $request)
    {
        $request->validate([
            'fichier_csv' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $lignes = file($request->file('fichier_csv')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $lignes || count($lignes) < 2) {
            return back()->with('erreur', 'Le fichier CSV est vide ou ne contient aucune ligne de données.');
        }

        $premiere = preg_replace('/^\xEF\xBB\xBF/', '', $lignes[0]);
        $delimiteur = str_contains($premiere, ';') ? ';' : ',';
        $entetes = array_map(fn ($h) => Str::lower(trim($h)), str_getcsv($premiere, $delimiteur));

        foreach (['code', 'intitule', 'filiere_code', 'semestre_code'] as $requis) {
            if (! in_array($requis, $entetes, true)) {
                return back()->with('erreur', "Colonne obligatoire manquante dans le CSV : {$requis}. Format attendu : code;intitule;filiere_code;semestre_code;niveau_code;coefficient;credits");
            }
        }

        $crees = 0;
        $erreurs = [];

        DB::transaction(function () use ($lignes, $delimiteur, $entetes, &$crees, &$erreurs) {
            foreach (array_slice($lignes, 1) as $index => $ligneBrute) {
                $numero = $index + 2;
                $valeurs = str_getcsv($ligneBrute, $delimiteur);
                if (count($valeurs) < count($entetes)) {
                    $valeurs = array_pad($valeurs, count($entetes), '');
                }
                $ligne = array_combine($entetes, array_slice($valeurs, 0, count($entetes)));
                $code = trim($ligne['code'] ?? '');
                $intitule = trim($ligne['intitule'] ?? '');
                $filiereCode = trim($ligne['filiere_code'] ?? '');
                $semestreCode = trim($ligne['semestre_code'] ?? '');
                $niveauCode = trim($ligne['niveau_code'] ?? '');

                if ($code === '' || $intitule === '' || $filiereCode === '' || $semestreCode === '') {
                    $erreurs[] = "Ligne {$numero} ignorée (champs obligatoires manquants).";
                    continue;
                }

                $filiere = Filiere::where('code', $filiereCode)->first();
                if (! $filiere) {
                    $erreurs[] = "Ligne {$numero} ({$code}) : filière « {$filiereCode} » introuvable.";
                    continue;
                }
                if (auth()->user()->role === 'chef_filiere' && (int) $filiere->responsable_id !== (int) auth()->id()) {
                    $erreurs[] = "Ligne {$numero} ({$code}) : accès refusé sur la filière « {$filiereCode} ».";
                    continue;
                }

                $semestre = Semestre::where('code', $semestreCode)
                    ->whereHas('niveau', function ($q) use ($filiere, $niveauCode) {
                        $q->where('filiere_id', $filiere->id);
                        if ($niveauCode !== '') {
                            $q->where('code', $niveauCode);
                        }
                    })->first();

                if (! $semestre) {
                    $erreurs[] = "Ligne {$numero} ({$code}) : semestre « {$semestreCode} » introuvable dans la filière {$filiereCode}.";
                    continue;
                }

                if (Module::where('code', $code)->exists()) {
                    $erreurs[] = "Ligne {$numero} ({$code}) : code de module déjà existant.";
                    continue;
                }

                $coef = is_numeric($ligne['coefficient'] ?? null) ? max(0.5, min(10, (float) $ligne['coefficient'])) : 1;
                $credits = is_numeric($ligne['credits'] ?? null) ? max(0, min(30, (int) $ligne['credits'])) : 3;

                $module = Module::create([
                    'code' => $code,
                    'intitule' => $intitule,
                    'filiere_id' => $filiere->id,
                    'semestre_id' => $semestre->id,
                    'coefficient' => $coef,
                    'credits' => $credits,
                    'statut' => 'actif',
                    'cloture' => false,
                ]);
                Audit::log('import_csv_module', $module, null, $module->toArray());
                $crees++;
            }
        });

        if ($crees === 0 && ! empty($erreurs)) {
            return back()->with('erreur', implode(' ', array_slice($erreurs, 0, 3)));
        }

        $message = "{$crees} module(s) importé(s) depuis le CSV.";
        if (! empty($erreurs)) {
            $message .= ' '.count($erreurs).' ligne(s) ignorée(s) : '.implode(' ', array_slice($erreurs, 0, 2));
        }

        return back()->with('success', $message);
    }

    public function storeDocument(Request $request)
    {
        $donnees = $request->validate([
            'cible' => 'required|string',
            'titre' => 'required|string|max:150',
            'type' => 'required|in:programme,reglement,bareme,autre',
            'fichier' => 'required|file|mimes:pdf,doc,docx,png,jpg,jpeg|max:10240',
        ]);

        [$typeCible, $idCible] = array_pad(explode(':', $donnees['cible'], 2), 2, null);
        $classe = match ($typeCible) {
            'departement' => Departement::class,
            'filiere' => Filiere::class,
            'module' => Module::class,
            default => abort(422, 'Cible invalide.'),
        };
        $cible = $classe::findOrFail((int) $idCible);

        if (auth()->user()->role === 'chef_filiere') {
            $filiereId = match ($typeCible) {
                'departement' => abort(403),
                'filiere' => (int) $cible->id,
                'module' => (int) $cible->filiere_id,
            };
            $this->autoriserFiliere($filiereId);
        }

        $fichier = $request->file('fichier');
        $ext = strtolower($fichier->getClientOriginalExtension() ?: 'pdf');
        $chemin = 'documents/'.Str::random(40).".{$ext}.enc";
        Storage::disk('local')->put($chemin, Crypt::encrypt($fichier->get()));

        $document = Document::create([
            'documentable_type' => $classe,
            'documentable_id' => $cible->getKey(),
            'titre' => $donnees['titre'],
            'type' => $donnees['type'],
            'chemin_fichier' => $chemin,
            'chiffre' => true,
            'ajoute_par' => auth()->id(),
        ]);
        Audit::log('ajout_document', $document, null, ['titre' => $document->titre, 'type' => $document->type, 'chiffre' => true]);

        return back()->with('success', "Le document « {$document->titre} » a été chiffré et ajouté.");
    }

    public function downloadDocument(Document $document)
    {
        abort_unless(Storage::disk('local')->exists($document->chemin_fichier), 404);

        $contenu = Storage::disk('local')->get($document->chemin_fichier);
        if ($document->chiffre) {
            try {
                $contenu = Crypt::decrypt($contenu);
            } catch (DecryptException) {
                // Fallback pour fichiers historiques non chiffrés
            }
        }

        $nomSansEnc = preg_replace('/\.enc$/', '', $document->chemin_fichier) ?? $document->chemin_fichier;
        $ext = pathinfo($nomSansEnc, PATHINFO_EXTENSION) ?: 'pdf';
        $nomTelechargement = Str::slug($document->titre).'.'.$ext;

        return response($contenu, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$nomTelechargement.'"',
        ]);
    }

    public function destroyDocument(Document $document)
    {
        if (auth()->user()->role === 'chef_filiere') {
            $cible = $document->documentable;
            $filiereId = $cible instanceof Filiere ? $cible->id : ($cible instanceof Module ? $cible->filiere_id : null);
            abort_unless($filiereId !== null, 403);
            $this->autoriserFiliere((int) $filiereId);
        }

        Storage::disk('local')->delete($document->chemin_fichier);
        Audit::log('suppression_document', $document, ['titre' => $document->titre]);
        $document->delete();

        return back()->with('success', 'Document supprimé.');
    }

    public function updateModule(Request $request, Module $module)
    {
        $this->autoriserFiliere($module->filiere_id);
        $donnees = $this->validerModule($request, $module);
        $this->autoriserFiliere((int) $donnees['filiere_id']);

        if (($module->notes()->exists() || $module->feuillesNotes()->exists())
            && ((int) $donnees['filiere_id'] !== (int) $module->filiere_id
                || (int) $donnees['semestre_id'] !== (int) $module->semestre_id)) {
            throw ValidationException::withMessages([
                'semestre_id' => 'La filière et le semestre ne peuvent pas être modifiés tant que ce module possède des notes ou des scans.',
            ]);
        }

        $avant = $module->toArray();
        $module->update($donnees);
        Audit::log('modification', $module, $avant, $module->toArray());

        return redirect()->route('organisation.index')->with('success', "Le module {$module->code} a été modifié.");
    }

    public function destroyModule(Module $module)
    {
        $this->autoriserFiliere($module->filiere_id);

        if ($module->notes()->exists() || $module->feuillesNotes()->exists()) {
            $avant = $module->only(['statut', 'cloture']);
            $module->update(['statut' => 'archive']);
            Audit::log('archivage_module', $module, $avant, $module->only(['statut', 'cloture']));

            return back()->with('success', "Le module {$module->code} a été archivé pour préserver son historique.");
        }

        Audit::log('suppression', $module, $module->toArray());
        $module->delete();

        return back()->with('success', "Le module {$module->code} a été supprimé.");
    }

    public function storeDepartement(Request $request)
    {
        abort_if(auth()->user()->role === 'chef_filiere', 403);
        $donnees = $this->validerElement($request, 'departement');
        $d = Departement::create($donnees);
        Audit::log('creation', $d, null, $d->toArray());

        return back()->with('success', "Le département {$d->nom} a été créé.");
    }

    public function storeFiliere(Request $request)
    {
        abort_if(auth()->user()->role === 'chef_filiere', 403);
        $donnees = $this->validerElement($request, 'filiere');
        $f = Filiere::create($donnees);
        Audit::log('creation', $f, null, $f->toArray());

        return back()->with('success', "La filière {$f->nom} a été créée.");
    }

    public function storeNiveau(Request $request)
    {
        $donnees = $this->validerElement($request, 'niveau');
        $this->autoriserFiliere((int) $donnees['filiere_id']);
        $n = Niveau::create($donnees);
        Audit::log('creation', $n, null, $donnees);

        return back()->with('success', "Le niveau {$n->libelle} a été créé.");
    }

    public function storeSemestre(Request $request)
    {
        $donnees = $this->validerElement($request, 'semestre');
        $niveau = Niveau::findOrFail($donnees['niveau_id']);
        $this->autoriserFiliere((int) $niveau->filiere_id);
        $s = Semestre::create($donnees);
        Audit::log('creation', $s, null, $donnees);

        return back()->with('success', "Le semestre {$s->libelle} a été créé.");
    }

    public function destroyElement(string $type, int $id)
    {
        $classe = $this->classeElement($type);
        $element = $classe::findOrFail($id);
        abort_if(auth()->user()->role === 'chef_filiere' && in_array($type, ['departement', 'filiere'], true), 403);
        $this->autoriserActionElement($type, $element);

        if ($this->aDependances($type, $element)) {
            return back()->with('erreur', 'Suppression refusée : cet élément contient des données rattachées. Supprimez ou archivez-les d’abord.');
        }

        Audit::log('suppression', $element, $element->toArray());
        $element->delete();

        return back()->with('success', 'Élément supprimé.');
    }

    public function cloturerModule(Module $module)
    {
        $this->autoriserFiliere($module->filiere_id);

        $avant = $module->only(['cloture']);
        $module->update(['cloture' => ! $module->cloture]);
        Audit::log($module->cloture ? 'cloture_module' : 'reouverture_module', $module, $avant, $module->only(['cloture']));

        return back()->with('success', $module->cloture
            ? "Le module {$module->code} a été clôturé."
            : "Le module {$module->code} a été rouvert.");
    }

    public function storeAnnee(Request $request)
    {
        abort_if(auth()->user()->role === 'chef_filiere', 403);
        $donnees = $request->validate([
            'libelle' => 'required|string|max:20|unique:annees_academiques,libelle',
            'date_debut' => 'required|date',
            'date_fin' => 'required|date|after:date_debut',
            'en_cours' => 'nullable|boolean',
        ]);

        $enCours = $request->boolean('en_cours');
        if ($enCours) {
            AnneeAcademique::query()->update(['en_cours' => false]);
        }

        $annee = AnneeAcademique::create([
            'libelle' => $donnees['libelle'],
            'date_debut' => $donnees['date_debut'],
            'date_fin' => $donnees['date_fin'],
            'en_cours' => $enCours,
            'archivee' => false,
        ]);
        Audit::log('creation', $annee, null, $annee->toArray());

        return back()->with('success', "Année académique {$annee->libelle} créée.");
    }

    public function activerAnnee(AnneeAcademique $annee)
    {
        abort_if(auth()->user()->role === 'chef_filiere', 403);
        AnneeAcademique::query()->update(['en_cours' => false]);
        $annee->update(['en_cours' => true, 'archivee' => false]);
        Audit::log('activation_annee', $annee);

        return back()->with('success', "Année académique {$annee->libelle} définie comme année en cours.");
    }

    public function archiverAnnee(AnneeAcademique $annee)
    {
        abort_if(auth()->user()->role === 'chef_filiere', 403);
        if ($annee->en_cours) {
            return back()->with('erreur', 'Activez une autre année académique avant d’archiver celle en cours.');
        }

        $annee->update(['archivee' => ! $annee->archivee]);
        Audit::log($annee->archivee ? 'archivage_annee' : 'desarchivage_annee', $annee);

        return back()->with('success', $annee->archivee
            ? "Année académique {$annee->libelle} archivée."
            : "Année académique {$annee->libelle} restaurée depuis les archives.");
    }

    private function validerModule(Request $request, ?Module $module = null): array
    {
        $donnees = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('modules')->ignore($module)],
            'intitule' => 'required|string|max:150',
            'filiere_id' => 'required|exists:filieres,id',
            'semestre_id' => 'required|exists:semestres,id',
            'responsable_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'enseignant')->where('actif', true)],
            'coefficient' => 'required|numeric|min:0.5|max:10',
            'credits' => 'required|integer|min:0|max:30',
            'statut' => 'required|in:'.implode(',', array_keys(Module::STATUTS)),
        ]);
        $donnees['cloture'] = $request->boolean('cloture');

        $semestreCompatible = Semestre::whereKey($donnees['semestre_id'])
            ->whereHas('niveau', fn ($query) => $query->where('filiere_id', $donnees['filiere_id']))
            ->exists();

        if (! $semestreCompatible) {
            throw ValidationException::withMessages([
                'semestre_id' => 'Le semestre sélectionné ne dépend pas de la filière choisie.',
            ]);
        }

        return $donnees;
    }

    private function classeElement(string $type): string
    {
        return match ($type) {
            'departement' => Departement::class,
            'filiere' => Filiere::class,
            'niveau' => Niveau::class,
            'semestre' => Semestre::class,
            default => abort(404),
        };
    }

    private function validerElement(Request $request, string $type, ?Model $element = null): array
    {
        return match ($type) {
            'departement' => $request->validate([
                'code' => ['required', 'string', 'max:20', Rule::unique('departements', 'code')->ignore($element?->getKey())],
                'nom' => 'required|string|max:150',
                'description' => 'nullable|string|max:5000',
                'chef_id' => 'nullable|exists:users,id',
            ]),
            'filiere' => $request->validate([
                'departement_id' => 'required|exists:departements,id',
                'code' => ['required', 'string', 'max:20', Rule::unique('filieres', 'code')->ignore($element?->getKey())],
                'nom' => 'required|string|max:150',
                'responsable_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'chef_filiere')->where('actif', true)],
            ]),
            'niveau' => $request->validate([
                'filiere_id' => 'required|exists:filieres,id',
                'code' => [
                    'required', 'string', 'max:10',
                    Rule::unique('niveaux', 'code')
                        ->where(fn ($query) => $query->where('filiere_id', $request->input('filiere_id')))
                        ->ignore($element?->getKey()),
                ],
                'libelle' => 'required|string|max:150',
            ]),
            'semestre' => $request->validate([
                'niveau_id' => 'required|exists:niveaux,id',
                'code' => [
                    'required', 'string', 'max:10',
                    Rule::unique('semestres', 'code')
                        ->where(fn ($query) => $query->where('niveau_id', $request->input('niveau_id')))
                        ->ignore($element?->getKey()),
                ],
                'libelle' => 'required|string|max:100',
            ]),
            default => abort(404),
        };
    }

    private function aDependances(string $type, Model $element): bool
    {
        return match ($type) {
            'departement' => $element->filieres()->exists(),
            'filiere' => $element->niveaux()->exists() || $element->modules()->exists(),
            'niveau' => $element->semestres()->exists() || $element->etudiants()->exists(),
            'semestre' => $element->modules()->exists(),
            default => abort(404),
        };
    }

    private function autoriserFiliere(int $filiereId): void
    {
        if (auth()->user()->role !== 'chef_filiere') {
            return;
        }

        $autorise = Filiere::whereKey($filiereId)
            ->where('responsable_id', auth()->id())
            ->exists();

        abort_unless($autorise, 403);
    }

    private function autoriserActionElement(string $type, Model $element): void
    {
        if (auth()->user()->role !== 'chef_filiere') {
            return;
        }

        $filiereId = match ($type) {
            'departement' => abort(403),
            'filiere' => (int) $element->getKey(),
            'niveau' => (int) $element->filiere_id,
            'semestre' => (int) $element->niveau?->filiere_id,
            default => abort(404),
        };

        $this->autoriserFiliere($filiereId);
    }
}
