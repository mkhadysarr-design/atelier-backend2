<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JournalController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'action' => 'nullable|string|max:100',
            'user_id' => 'nullable|integer|exists:users,id',
            'cible_type' => 'nullable|string|max:50',
            'date_debut' => 'nullable|date',
            'date_fin' => 'nullable|date',
        ]);

        $requete = $this->construireRequete($request);

        return view('journal.index', [
            'entrees' => $requete->paginate(25)->withQueryString(),
            'utilisateurs' => User::orderBy('nom')->orderBy('prenom')->get(),
            'cibles' => DB::table('journal_audit')->whereNotNull('cible_type')->distinct()->pluck('cible_type'),
        ]);
    }

    public function exportCsv(Request $request)
    {
        $lignes = $this->construireRequete($request)->limit(2000)->get();

        return response()->streamDownload(function () use ($lignes) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Date', 'Utilisateur', 'Action', 'Cible', 'ID Cible', 'Avant', 'Après', 'Motif', 'IP'], ';');
            foreach ($lignes as $e) {
                fputcsv($f, [
                    $e->created_at,
                    trim(($e->prenom ?? '').' '.($e->nom ?? '')),
                    $e->action,
                    $e->cible_type ?? '',
                    $e->cible_id ?? '',
                    $e->anciennes_valeurs ?? '',
                    $e->nouvelles_valeurs ?? '',
                    $e->motif ?? '',
                    $e->adresse_ip ?? '',
                ], ';');
            }
            fclose($f);
        }, 'journal_audit_'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function construireRequete(Request $request)
    {
        return DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->select('journal_audit.*', 'users.prenom', 'users.nom')
            ->when($request->action, function ($q, $a) {
                $echappe = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $a);
                $q->where('action', 'like', "%$echappe%");
            })
            ->when($request->user_id, fn ($q, $u) => $q->where('journal_audit.user_id', $u))
            ->when($request->cible_type, fn ($q, $c) => $q->where('journal_audit.cible_type', $c))
            ->when($request->date_debut, fn ($q, $d) => $q->whereDate('journal_audit.created_at', '>=', $d))
            ->when($request->date_fin, fn ($q, $d) => $q->whereDate('journal_audit.created_at', '<=', $d))
            ->orderByDesc('journal_audit.id');
    }
}
