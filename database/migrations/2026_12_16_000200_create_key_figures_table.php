<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Chiffres clés du site public (personnes, adherents, cas_assistes, montant_decaisse) :
        // l'administrateur peut remplacer le calcul automatique par une valeur saisie.
        // manual_value NULL (ou ligne absente) = calcul automatique à partir de la base.
        Schema::create('key_figures', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->unsignedBigInteger('manual_value')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('key_figures');
    }
};
