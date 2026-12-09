<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professeurs', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('prenom');
            $table->string('email');
            $table->string('telephone')->nullable();
            $table->string('specialite')->nullable();
            $table->decimal('taux_horaire', 10, 2)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('CREATE UNIQUE INDEX professeurs_email_unique_actif ON professeurs (email) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('professeurs');
    }
};
