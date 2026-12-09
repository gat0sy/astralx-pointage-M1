<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametres', function (Blueprint $table) {
            $table->id();
            $table->string('cle');
            $table->string('valeur');
            $table->string('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('CREATE UNIQUE INDEX parametres_cle_unique_actif ON parametres (cle) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres');
    }
};
