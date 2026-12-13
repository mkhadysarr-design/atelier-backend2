<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JournalController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['action' => 'nullable|string|max:100']);

        $entrees = DB::table('journal_audit')
            ->leftJoin('users', 'users.id', '=', 'journal_audit.user_id')
            ->select('journal_audit.*', 'users.prenom', 'users.nom')
            ->when($request->action, function ($q, $a) {
                $echappe = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $a);
                $q->where('action', 'like', "%$echappe%");
            })
            ->orderByDesc('journal_audit.id')
            ->paginate(25)->withQueryString();

        return view('journal.index', compact('entrees'));
    }
}
