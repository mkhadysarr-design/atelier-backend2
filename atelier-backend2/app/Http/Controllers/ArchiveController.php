<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\FeuilleNote;
use App\Models\Note;
use App\Support\Audit;
use App\Support\SauvegardeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Stockage & Archivage sécurisé par année académique, sauvegardes chiffrées,
 * politique de rétention et conformité RGPD.
 */
class ArchiveController extends Controller
{
    public function index(Request $request)
    {
        $role = auth()->user()->role;
        $annees = AnneeAcademique::orderByDesc('libelle')->get();
        $anneeId = $request->integer('annee_academique_id') ?: ($annees->first()?->id);
        $anneeSelectionnee = $anneeId ? $annees->firstWhere('id', $anneeId) : null;

        $feuilles = FeuilleNote::with('module.filiere', 'enseignant')
            ->when($anneeSelectionnee, fn ($q) => $q->where('annee_academique_id', $anneeSelectionnee->id))
            ->when($role === 'chef_filiere', fn ($q) => $q->whereHas('module.filiere', fn ($f) => $f->where('responsable_id', auth()->id())))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $statsAnnee = $anneeSelectionnee ? [
            'etudiants' => Etudiant::where('annee_academique_id', $anneeSelectionnee->id)->count(),
            'feuilles' => FeuilleNote::where('annee_academique_id', $anneeSelectionnee->id)->count(),
            'notes_verrouillees' => Note::where('annee_academique_id', $anneeSelectionnee->id)->where('statut', 'verrouille')->count(),
            'notes_validees' => Note::where('annee_academique_id', $anneeSelectionnee->id)->where('statut', 'valide')->count(),
        ] : null;

        $sauvegardes = $role === 'administrateur'
            ? DB::table('sauvegardes')->leftJoin('users', 'users.id', '=', 'sauvegardes.user_id')
                ->select('sauvegardes.*', 'users.prenom', 'users.nom')
                ->orderByDesc('sauvegardes.id')->limit(15)->get()
            : collect();

        $etudiantsRgpd = in_array($role, ['administrateur', 'scolarite'], true)
            ? Etudiant::with('niveau', 'annee')->orderBy('nom')->orderBy('prenom')->limit(100)->get()
            : collect();

        return view('archives.index', [
            'annees' => $annees,
            'anneeSelectionnee' => $anneeSelectionnee,
            'statsAnnee' => $statsAnnee,
            'feuilles' => $feuilles,
            'sauvegardes' => $sauvegardes,
            'retentionJours' => SauvegardeService::retentionJours(),
            'etudiantsRgpd' => $etudiantsRgpd,
        ]);
    }

    public function creerSauvegarde()
    {
        $sauvegarde = SauvegardeService::creerSauvegarde('manuelle', auth()->id());

        return back()->with('success', "Sauvegarde chiffrée créée : {$sauvegarde->nom_fichier}");
    }

    public function telechargerSauvegarde(int $id)
    {
        $sauvegarde = DB::table('sauvegardes')->where('id', $id)->first();
        abort_unless($sauvegarde, 404);

        $json = SauvegardeService::dechiffrer($sauvegarde);
        abort_unless($json !== null, 404);

        Audit::log('telechargement_sauvegarde', null, null, ['fichier' => $sauvegarde->nom_fichier]);
        $nomJson = preg_replace('/\.enc$/', '', $sauvegarde->nom_fichier) ?: 'sauvegarde.json';

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nomJson.'"',
        ]);
    }

    public function enregistrerRetention(Request $request)
    {
        $donnees = $request->validate([
            'retention_sauvegardes_jours' => 'required|integer|min:7|max:3650',
        ]);

        DB::table('parametres_systeme')->updateOrInsert(
            ['cle' => 'retention_sauvegardes_jours'],
            ['valeur' => (string) $donnees['retention_sauvegardes_jours'], 'updated_at' => now(), 'created_at' => now()]
        );

        $purges = SauvegardeService::appliquerRetention();
        Audit::log('maj_politique_retention', null, null, $donnees + ['purges' => $purges]);

        return back()->with('success', "Politique de rétention mise à jour ({$donnees['retention_sauvegardes_jours']} jours).");
    }

    public function exporterEtudiantRgpd(Etudiant $etudiant)
    {
        $etudiant->load('niveau.filiere.departement', 'annee', 'notes.module');
        $payload = [
            'export_rgpd' => [
                'genere_le' => now()->toIso8601String(),
                'finalite' => 'Portabilité et droit d’accès étudiant (RGPD)',
            ],
            'etudiant' => $etudiant->only(['matricule', 'prenom', 'nom', 'email', 'date_naissance', 'groupe']),
            'inscription' => [
                'annee' => $etudiant->annee?->libelle,
                'niveau' => $etudiant->niveau?->libelle,
                'filiere' => $etudiant->niveau?->filiere?->nom,
                'departement' => $etudiant->niveau?->filiere?->departement?->nom,
            ],
            'notes' => $etudiant->notes->map(fn ($n) => [
                'module' => $n->module?->code.' — '.$n->module?->intitule,
                'session' => $n->session,
                'devoir' => $n->note_devoir,
                'tp' => $n->note_tp,
                'cc' => $n->note_cc,
                'examen' => $n->note_examen,
                'moyenne' => $n->moyenne,
                'statut' => $n->statut,
            ])->all(),
        ];

        Audit::log('export_rgpd_etudiant', $etudiant, null, ['matricule' => $etudiant->matricule]);

        return response(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rgpd_etudiant_'.$etudiant->matricule.'.json"',
        ]);
    }

    public function anonymiserEtudiantRgpd(Etudiant $etudiant)
    {
        $avant = $etudiant->only(['prenom', 'nom', 'email', 'date_naissance']);
        $etudiant->update([
            'prenom' => 'Anonyme',
            'nom' => 'RGPD-'.$etudiant->id,
            'email' => null,
            'date_naissance' => null,
        ]);

        Audit::log('anonymisation_rgpd', $etudiant, $avant, $etudiant->only(['prenom', 'nom']), 'Demande d’effacement RGPD');

        return back()->with('success', "Dossier {$etudiant->matricule} anonymisé conformément au RGPD (les statistiques anonymisées restent intactes).");
    }
}
