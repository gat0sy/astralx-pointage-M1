<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pointages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affectation_id')->constrained('affectations');
            $table->date('date_cours');
            $table->dateTime('pointe_at');
            $table->string('statut', 10); // ACCEPTE | REFUSE
            $table->string('motif_refus')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['affectation_id', 'date_cours']);
        });

        DB::statement("ALTER TABLE pointages ADD CONSTRAINT pointages_statut_check CHECK (statut IN ('ACCEPTE', 'REFUSE'))");
        // Un seul pointage accepté par (affectation, date), même en cas de requêtes concurrentes.
        DB::statement("CREATE UNIQUE INDEX pointages_accepte_unique_actif ON pointages (affectation_id, date_cours) WHERE statut = 'ACCEPTE' AND deleted_at IS NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('pointages');
    }
};
