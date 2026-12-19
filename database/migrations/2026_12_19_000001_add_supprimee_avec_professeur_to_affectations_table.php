<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affectations', function (Blueprint $table) {
            // Vrai si l'affectation a été supprimée en même temps que son professeur :
            // restaurer le professeur ne restaure que celles-là.
            $table->boolean('supprimee_avec_professeur')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('affectations', function (Blueprint $table) {
            $table->dropColumn('supprimee_avec_professeur');
        });
    }
};
