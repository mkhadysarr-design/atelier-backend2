<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feuilles_notes', function (Blueprint $table) {
            $table->json('donnees_ocr')->nullable()->after('texte_ocr');
        });

        Schema::table('annees_academiques', function (Blueprint $table) {
            $table->boolean('archivee')->default(false)->after('en_cours');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->boolean('chiffre')->default(false)->after('chemin_fichier');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('signature_path')->nullable()->after('avatar');
            $table->string('signature_hash', 64)->nullable()->after('signature_path');
        });

        Schema::table('validations', function (Blueprint $table) {
            $table->boolean('signature_verifiee')->default(false)->after('commentaire');
            $table->string('signature_empreinte', 64)->nullable()->after('signature_verifiee');
        });

        Schema::create('sauvegardes', function (Blueprint $table) {
            $table->id();
            $table->string('nom_fichier');
            $table->string('chemin_fichier');
            $table->unsignedBigInteger('taille')->default(0);
            $table->boolean('chiffre')->default(true);
            $table->enum('type', ['automatique', 'manuelle'])->default('manuelle');
            $table->string('statut')->default('reussie');
            $table->string('empreinte_sha256', 64)->nullable();
            $table->timestamp('retention_jusqu_a')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('parametres_systeme', function (Blueprint $table) {
            $table->string('cle')->primary();
            $table->text('valeur')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres_systeme');
        Schema::dropIfExists('sauvegardes');

        Schema::table('validations', function (Blueprint $table) {
            $table->dropColumn(['signature_verifiee', 'signature_empreinte']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['signature_path', 'signature_hash']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('chiffre');
        });

        Schema::table('annees_academiques', function (Blueprint $table) {
            $table->dropColumn('archivee');
        });

        Schema::table('feuilles_notes', function (Blueprint $table) {
            $table->dropColumn('donnees_ocr');
        });
    }
};
