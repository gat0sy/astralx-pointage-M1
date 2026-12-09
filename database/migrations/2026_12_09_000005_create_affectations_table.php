<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affectations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professeur_id')->constrained('professeurs');
            $table->foreignId('cours_id')->constrained('cours');
            $table->foreignId('classe_id')->constrained('classes');
            $table->unsignedTinyInteger('jour_semaine'); // ISO : 1 = lundi … 7 = dimanche
            $table->time('heure_debut');
            $table->time('heure_fin');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->timestamps();
            $table->softDeletes();

            $table->index('professeur_id');
            $table->index('classe_id');
        });

        DB::statement('ALTER TABLE affectations ADD CONSTRAINT affectations_jour_semaine_check CHECK (jour_semaine BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE affectations ADD CONSTRAINT affectations_heures_check CHECK (heure_fin > heure_debut)');
        DB::statement('ALTER TABLE affectations ADD CONSTRAINT affectations_dates_check CHECK (date_fin >= date_debut)');
    }

    public function down(): void
    {
        Schema::dropIfExists('affectations');
    }
};
