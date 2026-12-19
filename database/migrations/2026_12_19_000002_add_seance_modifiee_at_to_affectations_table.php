<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affectations', function (Blueprint $table) {
            // Dernière modification d'un champ verrouillé par les pointages (tout sauf date_fin) :
            // un pointage supprimé avant cette date ne correspond plus à l'affectation.
            $table->dateTime('seance_modifiee_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('affectations', function (Blueprint $table) {
            $table->dropColumn('seance_modifiee_at');
        });
    }
};
