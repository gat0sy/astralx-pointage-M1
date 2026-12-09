<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professeur_id')->constrained('professeurs');
            $table->char('mois', 7); // AAAA-MM
            $table->decimal('total_heures', 8, 2);
            $table->decimal('taux_horaire', 10, 2);
            $table->decimal('montant', 12, 2);
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement("ALTER TABLE factures ADD CONSTRAINT factures_mois_check CHECK (mois ~ '^[0-9]{4}-(0[1-9]|1[0-2])$')");
        DB::statement('CREATE UNIQUE INDEX factures_professeur_mois_unique_actif ON factures (professeur_id, mois) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('factures');
    }
};
