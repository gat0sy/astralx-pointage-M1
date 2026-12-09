<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lignes_facture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained('factures');
            $table->foreignId('pointage_id')->constrained('pointages');
            $table->date('date_cours');
            $table->decimal('duree_heures', 6, 2);
            $table->decimal('montant', 12, 2);
            $table->timestamps();
            $table->softDeletes();

            $table->index('facture_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_facture');
    }
};
